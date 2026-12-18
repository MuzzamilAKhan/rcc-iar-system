<?php

namespace App\Http\Controllers;

use App\Services\Ccr\CcrSyntheticAiDraftGenerator;
use App\Services\Ccr\ImpactAreaCatalog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use RuntimeException;

/** Isolated CCR10 sandbox drafts. Never writes existing SME answers, CCR decisions or approvals. */
final class CcrAiAssessmentController
{
    private function assignment(Request $request, int $id): object
    {
        $row = DB::table('ccr_sme_assignments as a')
            ->join('change_control_records as c','c.id','=','a.change_control_record_id')
            ->where('a.id', $id)
            ->select('a.*','c.ccr_number','c.status as ccr_status')->first();
        abort_if(!$row, 404);
        abort_unless($request->user()->is_active && (int)$row->assigned_to_user_id === (int)$request->user()->id,403);
        abort_unless(DB::table('ccr_impact_decisions')->where('change_control_record_id',$row->change_control_record_id)
            ->where('area_code',$row->area_code)->where('decision','selected')->exists(),409);
        return $row;
    }

    private function draft(int $id): object
    {
        $draft = DB::table('ccr_ai_assessment_drafts')->where('id',$id)->first();
        abort_if(!$draft,404);
        return $draft;
    }

    private function audit(int $actor, int $draftId, string $action, array $metadata): void
    {
        // Never log prompts, returned text, human revisions, keys or confidential data.
        $now=now('UTC');
        DB::table('audit_logs')->insert([
            'actor_user_id'=>$actor,'entity_type'=>'ccr_ai_assessment_draft','entity_id'=>$draftId,
            'action'=>$action,'old_values'=>null,'new_values'=>json_encode($metadata,JSON_THROW_ON_ERROR),
            'created_at'=>$now,'updated_at'=>$now,
        ]);
    }

    public function index(Request $request, int $assignmentId): View
    {
        $assignment=$this->assignment($request,$assignmentId);
        $drafts=DB::table('ccr_ai_assessment_drafts')->where('ccr_sme_assignment_id',$assignmentId)->orderByDesc('id')->get();
        $areaLabel=ImpactAreaCatalog::AREAS[$assignment->area_code] ?? $assignment->area_code;
        $mode=config('ccr_ai.mode','simulated');
        return view('ccr.ai-drafts-index',compact('assignment','drafts','areaLabel','mode'));
    }

    public function generate(Request $request, int $assignmentId, CcrSyntheticAiDraftGenerator $generator): RedirectResponse
    {
        $assignment=$this->assignment($request,$assignmentId);
        abort_unless(app()->environment('local','testing'),403,'Synthetic AI evaluation is local-only.');
        abort_unless($assignment->ccr_status==='draft' && in_array($assignment->status,['assigned','draft','returned'],true),409);
        Validator::make($request->all(),['synthetic_acknowledged'=>['accepted']])->validate();
        $daily=DB::table('ccr_ai_assessment_drafts')->where('ccr_sme_assignment_id',$assignmentId)
            ->where('created_at','>=',now('UTC')->startOfDay())->count();
        abort_if($daily>=5,429,'Maximum five synthetic draft requests per assignment/day.');
        try { $generated=$generator->generate($assignment->area_code); }
        catch (RuntimeException $e) {
            // Avoid provider response bodies; show a generic failure and retain zero draft writes.
            return back()->withErrors(['provider'=>'Synthetic generation failed or external processing is disabled. Check local configuration.']);
        }
        $id=DB::transaction(function () use($assignment,$request,$generated) {
            $current=DB::table('ccr_sme_assignments')->where('id',$assignment->id)->lockForUpdate()->first();
            abort_unless($current && (int)$current->assigned_to_user_id===(int)$request->user()->id
                && in_array($current->status,['assigned','draft','returned'],true),409);
            abort_unless(DB::table('change_control_records')->where('id',$current->change_control_record_id)->value('status')==='draft',409);
            abort_if(DB::table('ccr_ai_assessment_drafts')->where('ccr_sme_assignment_id',$current->id)
                ->where('created_at','>=',now('UTC')->startOfDay())->count()>=5,429);
            $now=now('UTC');
            $id=DB::table('ccr_ai_assessment_drafts')->insertGetId([
                'ccr_sme_assignment_id'=>$current->id,'created_by_user_id'=>$request->user()->id,
                'mode'=>$generated['mode'],'model_identifier'=>$generated['model'],
                'prompt_version'=>'synthetic-v1','status'=>'draft',
                'suggested_answer'=>$generated['answer'],'suggested_conclusion'=>$generated['conclusion'],
                'suggested_rationale'=>$generated['rationale'],'suggested_actions'=>$generated['actions'],
                'evidence_state'=>'NO_VERIFIED_CITATIONS', 'created_at'=>$now,'updated_at'=>$now,
            ]);
            $this->audit((int)$request->user()->id,$id,'ccr.ai.synthetic_draft_created',[
                'assignment_id'=>(int)$current->id,'mode'=>$generated['mode'],'status'=>'draft',
                'prompt_version'=>'synthetic-v1','evidence'=>'NO_VERIFIED_CITATIONS',
            ]);
            return $id;
        });
        return redirect()->route('ccr.ai.show',$id)->with('success','Synthetic AI evaluation draft recorded. No real sources, approvals or SME answers changed.');
    }

    public function show(Request $request, int $id): View
    {
        $draft=$this->draft($id);
        $owner=$request->user()->is_active && (int)$draft->created_by_user_id===(int)$request->user()->id;
        $admin=$request->user()->is_active && $request->user()->hasRole('super-admin');
        abort_unless($owner || $admin,403);
        $assignment=DB::table('ccr_sme_assignments')->where('id',$draft->ccr_sme_assignment_id)->first();
        $ccr=DB::table('change_control_records')->where('id',$assignment->change_control_record_id)->first();
        $areaLabel=ImpactAreaCatalog::AREAS[$assignment->area_code] ?? $assignment->area_code;
        return view('ccr.ai-drafts-show',compact('draft','assignment','ccr','areaLabel','owner','admin'));
    }

    public function revise(Request $request, int $id): RedirectResponse
    {
        $draft=$this->draft($id);
        abort_unless($request->user()->is_active && (int)$draft->created_by_user_id===(int)$request->user()->id,403);
        abort_unless($draft->status==='draft',409);
        $data=Validator::make($request->all(),[
            'human_answer'=>['required',Rule::in(['yes','no','uncertain'])],
            'human_conclusion'=>['required',Rule::in(['potential_impact','no_impact','further_assessment'])],
            'human_rationale'=>['required','string','min:30','max:5000'],
            'human_actions'=>['required','string','min:10','max:3000'],
            'human_notes'=>['required','string','min:15','max:2000'],
        ])->validate();
        DB::transaction(function () use($id,$request,$data) {
            $row=DB::table('ccr_ai_assessment_drafts')->where('id',$id)->lockForUpdate()->first();
            abort_unless($row && $row->status==='draft' && (int)$row->created_by_user_id===(int)$request->user()->id,409);
            $assignment=DB::table('ccr_sme_assignments')->where('id',$row->ccr_sme_assignment_id)->first();
            abort_unless($assignment && (int)$assignment->assigned_to_user_id===(int)$request->user()->id
                && in_array($assignment->status,['assigned','draft','returned'],true)
                && DB::table('change_control_records')->where('id',$assignment->change_control_record_id)->value('status')==='draft',409);
            DB::table('ccr_ai_assessment_drafts')->where('id',$id)->update([
                'human_answer'=>$data['human_answer'],'human_conclusion'=>$data['human_conclusion'],
                'human_rationale'=>trim($data['human_rationale']),'human_actions'=>trim($data['human_actions']),
                'human_notes'=>trim($data['human_notes']),'updated_at'=>now('UTC'),
            ]);
            $this->audit((int)$request->user()->id,$id,'ccr.ai.human_draft_edited',['status'=>'draft','human_revision_recorded'=>true]);
        });
        return redirect()->route('ccr.ai.show',$id)->with('success','Human draft updated. Generated suggestion preserved separately.');
    }

    public function submit(Request $request, int $id): RedirectResponse
    {
        $draft=$this->draft($id);
        abort_unless($request->user()->is_active && (int)$draft->created_by_user_id===(int)$request->user()->id,403);
        DB::transaction(function () use($request,$id) {
            $row=DB::table('ccr_ai_assessment_drafts')->where('id',$id)->lockForUpdate()->first();
            abort_unless($row && $row->status==='draft',409);
            $assn=DB::table('ccr_sme_assignments')->where('id',$row->ccr_sme_assignment_id)->first();
            abort_unless($assn && (int)$assn->assigned_to_user_id===(int)$request->user()->id
                && in_array($assn->status,['assigned','draft','returned'],true)
                && DB::table('change_control_records')->where('id',$assn->change_control_record_id)->value('status')==='draft',409);
            abort_unless($row->human_answer && $row->human_conclusion && mb_strlen((string)$row->human_rationale)>=30
                && mb_strlen((string)$row->human_actions)>=10 && mb_strlen((string)$row->human_notes)>=15,422,
                'Complete independent human edits and notes before submission.');
            DB::table('ccr_ai_assessment_drafts')->where('id',$id)->update(['status'=>'submitted','submitted_at'=>now('UTC'),'updated_at'=>now('UTC')]);
            $this->audit((int)$request->user()->id,$id,'ccr.ai.draft_submitted',['status'=>'submitted']);
        });
        return redirect()->route('ccr.ai.show',$id)->with('success','Submitted for independent human technical review; no operational action.');
    }

    public function queue(Request $request): View
    {
        abort_unless($request->user()->is_active && $request->user()->hasRole('super-admin'),403);
        $drafts=DB::table('ccr_ai_assessment_drafts as d')
            ->join('ccr_sme_assignments as a','a.id','=','d.ccr_sme_assignment_id')
            ->join('change_control_records as c','c.id','=','a.change_control_record_id')
            ->whereIn('d.status',['submitted','reviewed','returned'])
            ->select('d.id','d.status','d.mode','a.area_code','c.ccr_number','d.created_by_user_id')
            ->orderByDesc('d.id')->paginate(20);
        return view('ccr.ai-drafts-queue',compact('drafts'));
    }

    public function decide(Request $request, int $id): RedirectResponse
    {
        abort_unless($request->user()->is_active && $request->user()->hasRole('super-admin'),403);
        $data=Validator::make($request->all(),[
            'decision'=>['required',Rule::in(['reviewed','returned'])],
            'review_reason'=>['required','string','min:20','max:3000'],
        ])->validate();
        DB::transaction(function () use($request,$id,$data) {
            $row=DB::table('ccr_ai_assessment_drafts')->where('id',$id)->lockForUpdate()->first();
            abort_if(!$row,404);
            abort_unless($row->status==='submitted',409);
            abort_unless((int)$row->created_by_user_id!==(int)$request->user()->id,403);
            DB::table('ccr_ai_assessment_drafts')->where('id',$id)->update([
                'status'=>$data['decision'],'reviewed_by_user_id'=>$request->user()->id,
                'reviewed_at'=>now('UTC'),'review_reason'=>trim($data['review_reason']),'updated_at'=>now('UTC'),
            ]);
            $this->audit((int)$request->user()->id,$id,'ccr.ai.independent_review',['status'=>$data['decision']]);
        });
        return redirect()->route('ccr.ai.show',$id)->with('success','Independent technical review recorded. Not approval, SME submission, authorization or implementation.');
    }
}
