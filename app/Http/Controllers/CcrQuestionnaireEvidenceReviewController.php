<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\View\View;

/** CCR7F: independent METADATA review, never source authenticity verification or questionnaire release. */
final class CcrQuestionnaireEvidenceReviewController
{
    private function admin(Request $request): void
    {
        abort_unless($request->user()->is_active && $request->user()->hasRole('super-admin'), 403);
    }

    private function qa(Request $request): void
    {
        abort_unless($request->user()->is_active && $request->user()->hasRole('qa-reviewer'), 403);
    }

    private function audit(Request $request, object $entry, string $action, string $newStatus): void
    {
        DB::table('audit_logs')->insert([
            'actor_user_id' => $request->user()->id,
            'entity_type' => 'ccr_questionnaire_source_evidence',
            'entity_id' => $entry->id,
            'action' => $action,
            'old_values' => json_encode(['status' => $entry->status], JSON_THROW_ON_ERROR),
            'new_values' => json_encode(['status' => $newStatus, 'questionnaire_version_id' => $entry->questionnaire_version_id], JSON_THROW_ON_ERROR),
            'created_at' => now('UTC'), 'updated_at' => now('UTC'),
        ]);
    }

    public function queue(Request $request): View
    {
        $this->qa($request);
        $entries = DB::table('ccr_questionnaire_source_evidence as e')
            ->join('ccr_questionnaire_versions as v', 'v.id', '=', 'e.questionnaire_version_id')
            ->where('e.reviewer_user_id', $request->user()->id)
            ->whereIn('e.status', ['submitted','verified','returned'])
            ->select(['e.id','e.evidence_reference','e.status','e.submitted_at','v.catalog_code','v.version'])
            ->orderByDesc('e.submitted_at')->paginate(20);
        return view('ccr.questionnaire-evidence-review-queue', compact('entries'));
    }

    public function show(Request $request, int $evidenceId): View
    {
        $entry = DB::table('ccr_questionnaire_source_evidence')->find($evidenceId);
        abort_if(!$entry, 404);
        $isAdmin = $request->user()->is_active && $request->user()->hasRole('super-admin');
        $isReviewer = $request->user()->is_active && $request->user()->hasRole('qa-reviewer')
            && (int) $entry->reviewer_user_id === (int) $request->user()->id;
        abort_unless($isAdmin || $isReviewer, 403);
        $version = DB::table('ccr_questionnaire_versions')->find($entry->questionnaire_version_id);
        abort_if(!$version, 404);
        $matches = trim($entry->document_identifier) === trim((string) $version->source_reference)
            && trim($entry->document_revision) === trim((string) $version->source_revision);
        $reviewers = $isAdmin && $entry->status === 'draft' ? User::role('qa-reviewer')
            ->where('is_active', true)
            ->where('id', '!=', $entry->recorded_by_user_id)
            ->where('id', '!=', $version->created_by_user_id)
            ->where('id', '!=', $version->submitted_by_user_id)
            ->orderBy('name')->get(['id','name']) : collect();
        return view('ccr.questionnaire-evidence-review', compact('entry','version','matches','reviewers','isAdmin','isReviewer'));
    }

    public function submit(Request $request, int $evidenceId): RedirectResponse
    {
        $this->admin($request);
        $data = Validator::make($request->all(), ['reviewer_user_id' => ['required','integer','exists:users,id']])->validate();
        DB::transaction(function () use ($request,$evidenceId,$data) {
            $entry = DB::table('ccr_questionnaire_source_evidence')->where('id',$evidenceId)->lockForUpdate()->first();
            abort_if(!$entry, 404);
            abort_unless($entry->status === 'draft', 409, 'Only draft evidence can be submitted.');
            $version = DB::table('ccr_questionnaire_versions')->find($entry->questionnaire_version_id);
            abort_if(!$version,404);
            abort_unless(trim((string)$entry->document_identifier) === trim((string)$version->source_reference)
                && trim((string)$entry->document_revision) === trim((string)$version->source_revision),
                409, 'Source document identifier/revision mismatch must remain unresolved.');
            $qa = User::find($data['reviewer_user_id']);
            abort_unless($qa && $qa->is_active && $qa->hasRole('qa-reviewer')
                && (int)$qa->id !== (int)$request->user()->id
                && (int)$qa->id !== (int)$entry->recorded_by_user_id
                && (int)$qa->id !== (int)$version->created_by_user_id
                && ($version->submitted_by_user_id === null || (int)$qa->id !== (int)$version->submitted_by_user_id),
                422, 'Choose an independent active QA reviewer.');
            DB::table('ccr_questionnaire_source_evidence')->where('id',$evidenceId)->update([
                'status'=>'submitted', 'submitted_by_user_id'=>$request->user()->id,
                'reviewer_user_id'=>$qa->id, 'submitted_at'=>now('UTC'), 'updated_at'=>now('UTC'),
            ]);
            $this->audit($request,$entry,'ccr.questionnaire.source_evidence_submitted','submitted');
        });
        return redirect()->route('ccr.questionnaires.evidence.review.show',$evidenceId)
            ->with('success','Metadata submitted for independent technical QA review. No source authenticity verified.');
    }

    public function decide(Request $request,int $evidenceId): RedirectResponse
    {
        $this->qa($request);
        $data = Validator::make($request->all(), [
            'decision'=>['required','in:verified,returned'],
            'review_comment'=>['required','string','min:15','max:5000'],
        ])->validate();
        DB::transaction(function () use ($request,$evidenceId,$data) {
            $entry = DB::table('ccr_questionnaire_source_evidence')->where('id',$evidenceId)->lockForUpdate()->first();
            abort_if(!$entry,404);
            abort_unless($entry->status==='submitted',409,'Evidence review decision already final or not submitted.');
            $version = DB::table('ccr_questionnaire_versions')->find($entry->questionnaire_version_id);
            abort_if(!$version,404);
            abort_unless((int)$entry->reviewer_user_id === (int)$request->user()->id
                && (int)$entry->recorded_by_user_id !== (int)$request->user()->id
                && (int)$entry->submitted_by_user_id !== (int)$request->user()->id
                && (int)$version->created_by_user_id !== (int)$request->user()->id
                && ($version->submitted_by_user_id === null || (int)$version->submitted_by_user_id !== (int)$request->user()->id), 403);
            // Recheck current source metadata; a mismatch cannot receive a positive metadata review.
            if ($data['decision']==='verified') {
                abort_unless(trim((string)$entry->document_identifier)===trim((string)$version->source_reference)
                    && trim((string)$entry->document_revision)===trim((string)$version->source_revision),409,'Source revision mismatch.');
            }
            DB::table('ccr_questionnaire_source_evidence')->where('id',$evidenceId)->update([
                'status'=>$data['decision'], 'reviewed_by_user_id'=>$request->user()->id,
                'reviewed_at'=>now('UTC'),'review_comment'=>trim($data['review_comment']),'updated_at'=>now('UTC'),
            ]);
            $this->audit($request,$entry,'ccr.questionnaire.source_evidence_metadata_review',$data['decision']);
        });
        return redirect()->route('ccr.questionnaires.evidence.review.show',$evidenceId)
            ->with('success','Independent metadata review recorded. NOT document authenticity, approval, activation or AI clearance.');
    }
}
