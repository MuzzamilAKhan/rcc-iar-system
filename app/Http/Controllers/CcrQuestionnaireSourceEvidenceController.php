<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\View\View;
use Illuminate\Validation\ValidationException;

/** CCR7E: reference-only, append-only SOURCE EVIDENCE METADATA. Never approval or verification. */
final class CcrQuestionnaireSourceEvidenceController
{
    private function requireAdmin(Request $request): void
    {
        abort_unless($request->user()->is_active && $request->user()->hasRole('super-admin'), 403);
    }

    public function show(Request $request, int $id): View
    {
        $this->requireAdmin($request);
        $version = DB::table('ccr_questionnaire_versions')->find($id);
        abort_if($version === null, 404);
        $entries = DB::table('ccr_questionnaire_source_evidence')
            ->where('questionnaire_version_id', $id)->orderBy('id')->get();
        return view('ccr.questionnaire-source-evidence', compact('version', 'entries'));
    }

    public function store(Request $request, int $id): RedirectResponse
    {
        $this->requireAdmin($request);
        $data = Validator::make($request->all(), [
            'document_identifier' => ['required', 'string', 'min:3', 'max:160'],
            'document_revision' => ['required', 'string', 'min:1', 'max:80'],
            'evidence_reference' => ['required', 'string', 'min:3', 'max:160', 'regex:/\A[A-Za-z0-9][A-Za-z0-9_.\/-]*\z/'],
            'custodian' => ['required', 'string', 'min:3', 'max:160'],
            'reference_location' => ['required', 'string', 'min:3', 'max:255'],
            'source_checked_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'metadata_only_confirmation' => ['accepted'],
        ])->validate();

        DB::transaction(function () use ($request, $id, $data): void {
            $version = DB::table('ccr_questionnaire_versions')->where('id', $id)->lockForUpdate()->first();
            abort_if($version === null, 404);
            // This register can document historical drafts, but never changes their status or source revision.
            abort_unless(in_array($version->status, ['draft', 'submitted', 'reviewed', 'returned'], true), 409,
                'Unknown questionnaire state.');
            if (DB::table('ccr_questionnaire_source_evidence')->where('questionnaire_version_id', $id)
                ->where('evidence_reference', $data['evidence_reference'])->exists()) {
                throw ValidationException::withMessages(['evidence_reference' => 'This reference already exists for this questionnaire version.']);
            }
            $now = now('UTC');
            $evidenceId = DB::table('ccr_questionnaire_source_evidence')->insertGetId([
                'questionnaire_version_id' => $id,
                'document_identifier' => trim($data['document_identifier']),
                'document_revision' => trim($data['document_revision']),
                'evidence_reference' => trim($data['evidence_reference']),
                'custodian' => trim($data['custodian']),
                'reference_location' => trim($data['reference_location']),
                'source_checked_on' => $data['source_checked_on'],
                'recorded_by_user_id' => $request->user()->id,
                'status' => 'draft',
                'created_at' => $now, 'updated_at' => $now,
            ]);
            // Deliberately omit private file locations, custodian names and any document body from audit payload.
            DB::table('audit_logs')->insert([
                'actor_user_id' => $request->user()->id,
                'entity_type' => 'ccr_questionnaire_source_evidence',
                'entity_id' => $evidenceId,
                'action' => 'ccr.questionnaire.source_evidence_draft_recorded',
                'old_values' => null,
                'new_values' => json_encode(['questionnaire_version_id' => $id, 'status' => 'draft'], JSON_THROW_ON_ERROR),
                'created_at' => $now, 'updated_at' => $now,
            ]);
        });

        return redirect()->route('ccr.questionnaires.evidence.show', $id)
            ->with('success', 'Reference-only evidence draft recorded. No source verification, approval or release granted.');
    }
}
