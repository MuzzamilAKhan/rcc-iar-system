<?php

namespace App\Http\Controllers;

use App\Services\Ccr\CcrAiEvidenceCoverage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Controlled fictional claim/reference mapping; never verifies external sources or modifies CCR decisions. */
final class CcrAiEvidenceController
{
    private function access(Request $request, int $draftId): array
    {
        $draft = DB::table('ccr_ai_assessment_drafts')->where('id', $draftId)->first();
        abort_if(!$draft, 404);
        $user = $request->user();
        $owner = $user->is_active && (int)$draft->created_by_user_id === (int)$user->id;
        $admin = $user->is_active && $user->hasRole('super-admin');
        abort_unless($owner || $admin, 403);
        return [$draft, $owner, $admin];
    }

    public function index(Request $request, int $draftId, CcrAiEvidenceCoverage $coverage): View
    {
        [$draft, $owner, $admin] = $this->access($request, $draftId);
        $report = $coverage->forDraft($draftId);
        return view('ccr.ai-evidence-coverage', compact('draft','owner','admin','report'));
    }

    public function store(Request $request, int $draftId): RedirectResponse
    {
        [$draft, $owner] = $this->access($request, $draftId);
        abort_unless($owner, 403);
        abort_unless($draft->status === 'draft', 409);
        abort_unless(app()->environment('local','testing'), 403);
        $data = Validator::make($request->all(), [
            'claim_slot' => ['required', Rule::in(['human_rationale','human_actions'])],
            'reference_code' => ['required','regex:/^TEST-[A-Z0-9-]{3,55}$/D'],
            'source_revision' => ['required','regex:/^TEST-REV-[A-Z0-9]{1,12}$/D'],
            'jurisdiction' => ['required',Rule::in(['EU','GB','NI','US','GLOBAL'])],
            'locator' => ['required','regex:/^TEST-LOC-[A-Z0-9-]{3,80}$/D'],
            'synthetic_acknowledged' => ['accepted'],
        ])->validate();
        DB::transaction(function () use($request, $draftId, $data) {
            $draft = DB::table('ccr_ai_assessment_drafts')->where('id', $draftId)->lockForUpdate()->first();
            abort_unless($draft && $draft->status === 'draft' && (int)$draft->created_by_user_id === (int)$request->user()->id, 409);
            abort_if(DB::table('ccr_ai_evidence_claims')->where('draft_id',$draftId)->count() >= 20, 422, 'Maximum 20 synthetic references per draft.');
            abort_if(DB::table('ccr_ai_evidence_claims')->where('draft_id',$draftId)->where('claim_slot',$data['claim_slot'])->where('reference_code',$data['reference_code'])->exists(),422,'Reference already mapped to this claim.');
            $now=now('UTC');
            $id=DB::table('ccr_ai_evidence_claims')->insertGetId([
                'draft_id'=>$draftId,'recorded_by_user_id'=>$request->user()->id,
                'claim_slot'=>$data['claim_slot'],'source_class'=>'synthetic_test_reference',
                'reference_code'=>$data['reference_code'],'source_revision'=>$data['source_revision'],
                'jurisdiction'=>$data['jurisdiction'],'locator'=>$data['locator'],
                'status'=>'submitted','created_at'=>$now,'updated_at'=>$now,
            ]);
            $this->audit((int)$request->user()->id,$id,'ccr.ai.synthetic_reference_recorded',['draft_id'=>$draftId,'claim_slot'=>$data['claim_slot'],'status'=>'submitted']);
        });
        return redirect()->route('ccr.ai.evidence.index',$draftId)->with('success','Fictional reference mapping recorded; no evidence verified.');
    }

    public function decide(Request $request, int $claimId): RedirectResponse
    {
        $item=DB::table('ccr_ai_evidence_claims')->where('id',$claimId)->first();
        abort_if(!$item,404);
        [$draft,$owner,$admin]=$this->access($request,(int)$item->draft_id);
        abort_unless($admin && !$owner,403);
        $data=Validator::make($request->all(),[
            'decision'=>['required',Rule::in(['metadata_checked','returned'])],
            'review_reason'=>['required','string','min:20','max:2000'],
        ])->validate();
        DB::transaction(function () use($request,$claimId,$data,$item) {
            $row=DB::table('ccr_ai_evidence_claims')->where('id',$claimId)->lockForUpdate()->first();
            abort_unless($row && $row->status==='submitted',409);
            abort_unless((int)$row->recorded_by_user_id !== (int)$request->user()->id,403);
            DB::table('ccr_ai_evidence_claims')->where('id',$claimId)->update([
                'status'=>$data['decision'],'review_reason'=>trim($data['review_reason']),
                'reviewed_by_user_id'=>$request->user()->id,'reviewed_at'=>now('UTC'),'updated_at'=>now('UTC'),
            ]);
            $this->audit((int)$request->user()->id,$claimId,'ccr.ai.synthetic_reference_metadata_review',[
                'draft_id'=>(int)$row->draft_id,'status'=>$data['decision'],
            ]);
        });
        return redirect()->route('ccr.ai.evidence.index',$item->draft_id)->with('success','Synthetic reference metadata decision recorded. Real source is NOT verified.');
    }

    private function audit(int $userId, int $id, string $action, array $metadata): void
    {
        $now=now('UTC');
        DB::table('audit_logs')->insert([
            'actor_user_id'=>$userId,'entity_type'=>'ccr_ai_evidence_claim','entity_id'=>$id,
            'action'=>$action,'old_values'=>null,'new_values'=>json_encode($metadata,JSON_THROW_ON_ERROR),
            'created_at'=>$now,'updated_at'=>$now,
        ]);
    }
}
