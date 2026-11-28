<?php

namespace App\Http\Controllers;

use App\Services\Ccr\CcrApprovalReadiness;
use App\Services\Ccr\CcrQaSnapshot;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\View\View;

/** CCR6B: independent QA PRE-approval only. Not CRB, implementation or market release. */
final class CcrQaPreapprovalController
{
    private function ccr(int $id): object
    {
        $ccr = DB::table('change_control_records')->where('id',$id)->first();
        abort_if(!$ccr,404);
        return $ccr;
    }

    private function ownerOrAdmin(Request $request, object $ccr): void
    {
        abort_unless((int)$ccr->created_by === (int)$request->user()->id || $request->user()->hasRole('super-admin'),403);
    }

    private function audit(Request $request, int $id, string $action, array $old, array $new): void
    {
        $now=now('UTC');
        DB::table('audit_logs')->insert([
            'actor_user_id'=>$request->user()->id,'entity_type'=>'change_control_record','entity_id'=>$id,
            'action'=>$action,'old_values'=>json_encode($old,JSON_THROW_ON_ERROR),
            'new_values'=>json_encode($new,JSON_THROW_ON_ERROR),'created_at'=>$now,'updated_at'=>$now,
        ]);
    }

    public function show(Request $request, int $id, CcrApprovalReadiness $readiness, CcrQaSnapshot $snapshot): View
    {
        $ccr=$this->ccr($id);
        $row=DB::table('ccr_qa_preapprovals')->where('change_control_record_id',$id)->first();
        $this->authorizeViewer($request,$ccr,$row);
        $report=$readiness->inspect($id);
        $stale=$row && $row->snapshot_hash && !hash_equals($row->snapshot_hash,$snapshot->hash($id));
        $reviewers=\App\Models\User::role('qa-reviewer')->where('is_active',true)->orderBy('name')->get(['id','name']);
        $reviewerName=$row ? DB::table('users')->where('id',$row->reviewer_user_id)->value('name') : null;
        return view('ccr.qa-preapproval',compact('ccr','row','report','stale','reviewers','reviewerName'));
    }

    private function authorizeViewer(Request $request, object $ccr, ?object $row): void
    {
        abort_unless((int)$ccr->created_by === (int)$request->user()->id
            || $request->user()->hasRole('super-admin')
            || ($row && (int)$row->reviewer_user_id === (int)$request->user()->id && $request->user()->hasRole('qa-reviewer')),403);
    }

    public function queue(Request $request): View
    {
        abort_unless($request->user()->hasRole('qa-reviewer'),403);
        $items=DB::table('ccr_qa_preapprovals as q')
            ->join('change_control_records as c','c.id','=','q.change_control_record_id')
            ->where('q.reviewer_user_id',$request->user()->id)
            ->select('q.change_control_record_id','q.status','c.ccr_number','c.title')
            ->orderByDesc('q.id')->paginate(20);
        return view('ccr.qa-queue',compact('items'));
    }

    public function assign(Request $request, int $id): RedirectResponse
    {
        abort_unless($request->user()->hasRole('super-admin'),403);
        $input=Validator::make($request->all(),['reviewer_user_id'=>['required','integer','exists:users,id']])->validate();
        DB::transaction(function () use($request,$id,$input) {
            $ccr=DB::table('change_control_records')->where('id',$id)->lockForUpdate()->first();
            abort_if(!$ccr,404);
            abort_unless($ccr->status==='draft',409);
            abort_unless((int)$ccr->created_by !== (int)$input['reviewer_user_id'],409,'CCR owner cannot be independent QA reviewer.');
            $user=\App\Models\User::findOrFail($input['reviewer_user_id']);
            abort_unless($user->is_active && $user->hasRole('qa-reviewer'),422,'Select an active QA reviewer.');
            abort_unless(!DB::table('ccr_qa_preapprovals')->where('change_control_record_id',$id)->exists(),409,'QA reviewer is already assigned.');
            $now=now('UTC');
            DB::table('ccr_qa_preapprovals')->insert([
                'change_control_record_id'=>$id,'reviewer_user_id'=>$user->id,'assigned_by_user_id'=>$request->user()->id,
                'status'=>'assigned','created_at'=>$now,'updated_at'=>$now,
            ]);
            $this->audit($request,$id,'ccr.qa.assigned',[],['reviewer_user_id'=>$user->id]);
        });
        return redirect()->route('ccr.qa.show',$id)->with('success','Independent QA reviewer assigned. No approval granted.');
    }

    public function submit(Request $request, int $id, CcrApprovalReadiness $readiness, CcrQaSnapshot $snapshot): RedirectResponse
    {
        $ccr=$this->ccr($id);
        abort_unless((int)$ccr->created_by===(int)$request->user()->id,403);
        DB::transaction(function () use($request,$id,$readiness,$snapshot) {
            $ccr=DB::table('change_control_records')->where('id',$id)->lockForUpdate()->first();
            abort_unless($ccr && $ccr->status==='draft',409);
            $row=DB::table('ccr_qa_preapprovals')->where('change_control_record_id',$id)->lockForUpdate()->first();
            abort_unless($row && in_array($row->status,['assigned','returned'],true),409);
            $reviewer=\App\Models\User::find($row->reviewer_user_id);
            abort_unless($reviewer && $reviewer->is_active && $reviewer->hasRole('qa-reviewer') && (int)$reviewer->id !== (int)$ccr->created_by,409);
            abort_unless($readiness->inspect($id)['blocker_count']===0,409,'Resolve all preliminary readiness blockers before QA submission.');
            $now=now('UTC');
            DB::table('ccr_qa_preapprovals')->where('id',$row->id)->update([
                'status'=>'submitted','snapshot_hash'=>$snapshot->hash($id),'submitted_by_user_id'=>$request->user()->id,
                'submitted_at'=>$now,'decided_by_user_id'=>null,'decided_at'=>null,'decision_comment'=>null,'updated_at'=>$now,
            ]);
            $this->audit($request,$id,'ccr.qa.submitted',['status'=>$row->status],['status'=>'submitted']);
        });
        return redirect()->route('ccr.qa.show',$id)->with('success','QA pre-approval package submitted; no CRB or implementation authorization.');
    }

    public function decide(Request $request, int $id, CcrApprovalReadiness $readiness, CcrQaSnapshot $snapshot): RedirectResponse
    {
        $input=Validator::make($request->all(),[
            'decision'=>['required','in:preapproved,returned,rejected'],
            'decision_comment'=>['required','string','min:15','max:5000'],
        ])->validate();
        DB::transaction(function () use($request,$id,$input,$readiness,$snapshot) {
            $ccr=DB::table('change_control_records')->where('id',$id)->lockForUpdate()->first();
            abort_if(!$ccr,404);
            $row=DB::table('ccr_qa_preapprovals')->where('change_control_record_id',$id)->lockForUpdate()->first();
            abort_unless($row && $row->status==='submitted',409,'Only submitted QA packages can receive a decision.');
            abort_unless($ccr->status==='draft',409);
            abort_unless((int)$row->reviewer_user_id===(int)$request->user()->id && $request->user()->hasRole('qa-reviewer'),403);
            abort_unless((int)$ccr->created_by!==(int)$request->user()->id && (int)$row->submitted_by_user_id!==(int)$request->user()->id,403);
            if ($input['decision']==='preapproved') {
                abort_unless($readiness->inspect($id)['blocker_count']===0,409,'Readiness blockers remain.');
                abort_unless($row->snapshot_hash && hash_equals($row->snapshot_hash,$snapshot->hash($id)),409,'QA package is stale; return and resubmit.');
            }
            $now=now('UTC');
            DB::table('ccr_qa_preapprovals')->where('id',$row->id)->update([
                'status'=>$input['decision'],'decided_by_user_id'=>$request->user()->id,
                'decided_at'=>$now,'decision_comment'=>trim($input['decision_comment']),'updated_at'=>$now,
            ]);
            $this->audit($request,$id,'ccr.qa.decided',['status'=>'submitted'],['status'=>$input['decision'],'comment'=>trim($input['decision_comment'])]);
        });
        return redirect()->route('ccr.qa.show',$id)->with('success','QA decision recorded. No CRB, market release or implementation authorization.');
    }
}
