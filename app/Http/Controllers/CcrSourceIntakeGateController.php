<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Ccr\CcrSourceIntakeGate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Restricted source-intake governance *request*, not permission or secure content ingestion. */
final class CcrSourceIntakeGateController
{
    private function admin(Request $request): void
    {
        abort_unless($request->user()->is_active && $request->user()->hasRole('super-admin'), 403);
    }

    private function qa(Request $request): void
    {
        abort_unless($request->user()->is_active && $request->user()->hasRole('qa-reviewer'), 403);
    }

    private function audit(int $user, int $id, string $action, string $status): void
    {
        $now = now('UTC');
        DB::table('audit_logs')->insert([
            'actor_user_id' => $user, 'entity_type' => 'ccr_source_intake_gate', 'entity_id' => $id,
            'action' => $action, 'old_values' => null,
            'new_values' => json_encode(['status' => $status], JSON_THROW_ON_ERROR),
            'created_at' => $now, 'updated_at' => $now,
        ]);
    }

    public function show(Request $request, int $versionId, CcrSourceIntakeGate $gate): View
    {
        $doc = DB::table('ccr_kb_document_versions')->where('id', $versionId)->first();
        abort_if(!$doc, 404);
        $record = DB::table('ccr_source_intake_gates')->where('kb_version_id', $versionId)->first();
        $isAdmin = $request->user()->is_active && $request->user()->hasRole('super-admin');
        $isReviewer = $record && $request->user()->is_active && $request->user()->hasRole('qa-reviewer')
            && (int) $record->reviewer_user_id === (int) $request->user()->id;
        abort_unless($isAdmin || $isReviewer, 403);
        $report = $gate->report($doc, $record);
        $reviewers = $isAdmin && !$record ? User::role('qa-reviewer')->where('is_active', true)
            ->where('id', '!=', $request->user()->id)->orderBy('name')->get(['id','name']) : collect();
        return view('ccr.source-intake-gate', compact('doc','record','isAdmin','isReviewer','report','reviewers'));
    }

    public function store(Request $request, int $versionId, CcrSourceIntakeGate $gate): RedirectResponse
    {
        $this->admin($request);
        $data = Validator::make($request->all(), [
            'purpose' => ['required', Rule::in(['assessment_evidence','regulatory_reference','quality_reference'])],
            'declared_rights' => ['required', Rule::in(['unverified','owner_claimed','license_claimed','public_claimed'])],
            'handling_class' => ['required', Rule::in(['internal','confidential','restricted','public_reference'])],
            'processing_boundary' => ['required', Rule::in(['internal_only','provider_review_required'])],
            'storage_policy' => ['required', Rule::in(['restricted_storage_pending','security_review_pending'])],
            'reviewer_user_id' => ['required','integer','exists:users,id'],
            'metadata_only_confirmed' => ['accepted'],
        ])->validate();
        $qa = User::find($data['reviewer_user_id']);
        abort_unless($qa && $qa->is_active && $qa->hasRole('qa-reviewer') && $qa->id !== $request->user()->id, 422);
        $id = DB::transaction(function () use ($request,$versionId,$data,$gate): int {
            $doc = DB::table('ccr_kb_document_versions')->where('id',$versionId)->lockForUpdate()->first();
            abort_if(!$doc,404);
            abort_unless($doc->status === 'technically_reviewed', 409);
            abort_unless((int) $doc->version === (int) DB::table('ccr_kb_document_versions')->where('document_code',$doc->document_code)->max('version'), 409);
            abort_if(DB::table('ccr_source_intake_gates')->where('kb_version_id',$versionId)->exists(), 409);
            $row = (object) $data;
            $now = now('UTC');
            $id = DB::table('ccr_source_intake_gates')->insertGetId([
                'kb_version_id' => $versionId,
                'purpose' => $row->purpose, 'declared_rights' => $row->declared_rights,
                'handling_class' => $row->handling_class,'processing_boundary' => $row->processing_boundary,
                'storage_policy' => $row->storage_policy,'request_sha256' => $gate->fingerprint($doc,$row),
                'status' => 'submitted','created_by_user_id' => $request->user()->id,
                'reviewer_user_id' => $row->reviewer_user_id,
                'created_at' => $now,'updated_at' => $now,
            ]);
            $this->audit((int)$request->user()->id,$id,'ccr.source_intake.request_submitted','submitted');
            return $id;
        });
        return redirect()->route('ccr.source-intake.show',$versionId)
            ->with('success','Restricted source intake request metadata recorded. No document uploaded and no usage authorized.');
    }

    public function queue(Request $request): View
    {
        $this->qa($request);
        $items = DB::table('ccr_source_intake_gates as g')
            ->join('ccr_kb_document_versions as d','d.id','=','g.kb_version_id')
            ->where('g.reviewer_user_id',$request->user()->id)
            ->select('g.id','g.kb_version_id','g.status','d.document_code','d.version')
            ->orderByDesc('g.id')->get();
        return view('ccr.source-intake-queue',compact('items'));
    }

    public function decide(Request $request, int $versionId, CcrSourceIntakeGate $gate): RedirectResponse
    {
        $this->qa($request);
        $data = Validator::make($request->all(),[
            'decision' => ['required',Rule::in(['metadata_checked','returned'])],
            'review_reason' => ['required','string','min:20','max:2000'],
        ])->validate();
        DB::transaction(function () use($request,$versionId,$data,$gate) {
            $record=DB::table('ccr_source_intake_gates')->where('kb_version_id',$versionId)->lockForUpdate()->first();
            abort_if(!$record,404);
            abort_unless($record->status==='submitted',409);
            abort_unless((int)$record->reviewer_user_id === (int)$request->user()->id
                && (int)$record->created_by_user_id !== (int)$request->user()->id,403);
            $doc=DB::table('ccr_kb_document_versions')->where('id',$versionId)->first();
            abort_unless($doc && $doc->status === 'technically_reviewed'
                && (int)$doc->version === (int) DB::table('ccr_kb_document_versions')->where('document_code',$doc->document_code)->max('version')
                && hash_equals($record->request_sha256,$gate->fingerprint($doc,$record)),409);
            DB::table('ccr_source_intake_gates')->where('id',$record->id)->update([
                'status'=>$data['decision'],'review_decision'=>$data['decision'],
                'review_reason'=>trim($data['review_reason']), 'reviewed_by_user_id'=>$request->user()->id,
                'reviewed_at'=>now('UTC'),'updated_at'=>now('UTC'),
            ]);
            $this->audit((int)$request->user()->id,(int)$record->id,'ccr.source_intake.metadata_review',$data['decision']);
        });
        return redirect()->route('ccr.source-intake.show',$versionId)
            ->with('success','Source intake metadata review recorded. No license or document access authorization.');
    }
}
