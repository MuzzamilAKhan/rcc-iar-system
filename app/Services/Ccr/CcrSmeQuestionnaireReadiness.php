<?php

namespace App\Services\Ccr;

use Illuminate\Support\Facades\DB;

/** CCR8B: computed, confidential-content-free preview. Never persists a snapshot or authorizes usage. */
final class CcrSmeQuestionnaireReadiness
{
    public function inspect(object $assignment): array
    {
        $version = DB::table('ccr_questionnaire_versions')
            ->where('area_code', $assignment->area_code)
            ->select('id', 'status', 'source_reference', 'source_revision', 'created_by_user_id',
                'submitted_by_user_id', 'reviewer_user_id', 'reviewed_by_user_id',
                'submitted_at', 'reviewed_at', 'review_comment', 'effective_date')
            ->orderByDesc('id')->first();

        $blockers = [];
        $warnings = [];
        $details = [
            'candidate_present' => $version !== null,
            'area_matches' => $version !== null,
            'technical_review' => $version?->status === 'reviewed' ? 'RECORDED' : 'NOT_COMPLETED',
            'source_metadata' => 'NOT_CHECKED',
            'evidence_metadata' => 'NOT_VERIFIED',
            'audit_trace' => 'NOT_CHECKED',
        ];

        if ($version === null) {
            $blockers[] = 'NO_CATALOG_VERSION_FOR_ASSIGNED_AREA';
        } else {
            if ($version->status !== 'reviewed') {
                $blockers[] = 'QUESTIONNAIRE_TECHNICAL_REVIEW_INCOMPLETE';
            }
            if (!trim((string) $version->source_reference) || !trim((string) $version->source_revision)) {
                $blockers[] = 'SOURCE_REFERENCE_OR_REVISION_MISSING';
            } else {
                $details['source_metadata'] = 'RECORDED_ONLY';
            }
            if ($version->status === 'reviewed') {
                $independent = $version->created_by_user_id !== null
                    && $version->submitted_by_user_id !== null
                    && $version->reviewer_user_id !== null
                    && $version->reviewed_by_user_id !== null
                    && (int) $version->reviewer_user_id === (int) $version->reviewed_by_user_id
                    && (int) $version->created_by_user_id !== (int) $version->reviewer_user_id
                    && (int) $version->submitted_by_user_id !== (int) $version->reviewer_user_id
                    && $version->submitted_at !== null && $version->reviewed_at !== null
                    && strtotime((string) $version->reviewed_at) >= strtotime((string) $version->submitted_at)
                    && mb_strlen(trim((string) $version->review_comment)) >= 15;
                if (!$independent) $blockers[] = 'TECHNICAL_REVIEW_PROVENANCE_INCOMPLETE';
            }
            // Audit metadata, not private question text or document paths.
            $eventCounts = DB::table('audit_logs')
                ->where('entity_type', 'ccr_questionnaire_version')
                ->where('entity_id', $version->id)
                ->whereIn('action', ['ccr.questionnaire.draft_created', 'ccr.questionnaire.submitted', 'ccr.questionnaire.technical_review'])
                ->select('action', DB::raw('COUNT(*) as total'))->groupBy('action')->pluck('total', 'action');
            $auditOK = (int) ($eventCounts['ccr.questionnaire.draft_created'] ?? 0) === 1;
            if ($version->status === 'reviewed') {
                $auditOK = $auditOK && (int) ($eventCounts['ccr.questionnaire.submitted'] ?? 0) === 1
                    && (int) ($eventCounts['ccr.questionnaire.technical_review'] ?? 0) === 1;
            }
            $details['audit_trace'] = $auditOK ? 'EVENTS_PRESENT' : 'REQUIRES_REVIEW';
            if (!$auditOK) $blockers[] = 'QUESTIONNAIRE_AUDIT_EVENTS_INCOMPLETE';

            $evidence = DB::table('ccr_questionnaire_source_evidence')
                ->where('questionnaire_version_id', $version->id)
                ->select('id', 'document_identifier', 'document_revision', 'status', 'recorded_by_user_id',
                    'submitted_by_user_id', 'reviewer_user_id', 'reviewed_by_user_id', 'submitted_at', 'reviewed_at')
                ->get();
            $validEvidence = 0;
            $mismatches = 0;
            foreach ($evidence as $row) {
                $matches = trim((string) $row->document_identifier) === trim((string) $version->source_reference)
                    && trim((string) $row->document_revision) === trim((string) $version->source_revision);
                if (!$matches) { ++$mismatches; continue; }
                if ($row->status !== 'verified') continue;
                $independent = $row->recorded_by_user_id !== null && $row->submitted_by_user_id !== null
                    && $row->reviewer_user_id !== null && $row->reviewed_by_user_id !== null
                    && (int) $row->reviewer_user_id === (int) $row->reviewed_by_user_id
                    && (int) $row->recorded_by_user_id !== (int) $row->reviewer_user_id
                    && (int) $row->submitted_by_user_id !== (int) $row->reviewer_user_id
                    && $row->submitted_at !== null && $row->reviewed_at !== null
                    && strtotime((string) $row->reviewed_at) >= strtotime((string) $row->submitted_at);
                if ($independent) ++$validEvidence;
            }
            $details['evidence_metadata'] = $validEvidence > 0 ? 'MATCHING_METADATA_REVIEW_RECORDED' : 'NOT_VERIFIED';
            if ($validEvidence === 0) $blockers[] = 'NO_MATCHING_INDEPENDENTLY_REVIEWED_EVIDENCE_METADATA';
            if ($mismatches > 0) $warnings[] = 'SOURCE_REVISION_MISMATCH_EXISTS';
            if ($version->effective_date !== null) $warnings[] = 'UNAUTHORIZED_EFFECTIVE_DATE_PRESENT';
        }

        // Deliberately unconditional: formal signatory release and per-assignment binding do not exist.
        $blockers[] = 'FORMAL_QUESTIONNAIRE_RELEASE_NOT_CONFIGURED';
        $blockers[] = 'ASSIGNMENT_VERSION_BINDING_NOT_CONFIGURED';

        return [
            'assignment_id' => (int) $assignment->id,
            'area_code' => $assignment->area_code,
            'assignment_status' => $assignment->status,
            'ccr_status' => $assignment->ccr_status,
            'status' => 'NOT_ELIGIBLE',
            'snapshot_type' => 'LIVE_READ_ONLY_PREVIEW',
            'details' => $details,
            'blockers' => $blockers,
            'warnings' => $warnings,
            'release_allowed' => false,
            'binding_allowed' => false,
            'question_text_visible' => false,
            'ai_generation_allowed' => false,
        ];
    }
}
