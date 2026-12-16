<?php

namespace App\Services\Ccr;

use Illuminate\Support\Facades\DB;

/**
 * CCR8C: a transient, content-free candidate handoff manifest for ONE already
 * authorized SME assignment. Not saved, not an approval, not a release token.
 * Catalog families sharing an impact area are deliberately treated as ambiguous.
 */
final class CcrSmeQuestionnaireSnapshotManifest
{
    public function inspect(object $assignment): array
    {
        $catalogs = DB::table('ccr_questionnaire_versions')
            ->where('area_code', $assignment->area_code)
            ->distinct()->count('catalog_code');

        // Pick a deterministic descriptive candidate, not an approved or bound version.
        $candidate = DB::table('ccr_questionnaire_versions')
            ->where('area_code', $assignment->area_code)
            ->select('id', 'version', 'status', 'updated_at')
            ->orderByDesc('version')->orderByDesc('id')->first();

        // Count only; never read ccr_questionnaire_questions.question_text.
        $questionCount = $candidate === null ? 0 : DB::table('ccr_questionnaire_questions')
            ->where('questionnaire_version_id', $candidate->id)->count();

        $blockers = [];
        if ($candidate === null) $blockers[] = 'NO_CANDIDATE_VERSION';
        if ($catalogs > 1) $blockers[] = 'MULTIPLE_CATALOG_FAMILIES_REQUIRE_AUTHORIZED_SELECTION';
        if ($candidate !== null && $candidate->status !== 'reviewed') {
            $blockers[] = 'LATEST_CANDIDATE_NOT_TECHNICALLY_REVIEWED';
        }
        if ($candidate !== null && $questionCount === 0) $blockers[] = 'CANDIDATE_HAS_NO_QUESTIONS';
        $blockers[] = 'FORMAL_QUESTIONNAIRE_RELEASE_NOT_CONFIGURED';
        $blockers[] = 'ASSIGNMENT_VERSION_BINDING_NOT_CONFIGURED';

        // Diagnostic checksum only: NOT an attestation, signature, entitlement or durable snapshot.
        // Changing the assignment state or candidate's metadata changes this value on next GET.
        $basis = [
            (int) $assignment->id, (string) $assignment->area_code,
            (string) $assignment->status, (string) $assignment->ccr_status,
            $candidate === null ? null : (int) $candidate->id,
            $candidate === null ? null : (int) $candidate->version,
            $candidate?->status, $candidate?->updated_at,
            $catalogs, $questionCount,
        ];
        $checksum = strtoupper(substr(hash('sha256', json_encode($basis, JSON_THROW_ON_ERROR)), 0, 20));

        return [
            'kind' => 'NON_PERSISTED_METADATA_MANIFEST',
            'candidate_selection' => 'LATEST_VERSION_IN_ASSIGNED_AREA_ONLY',
            'candidate_version' => $candidate === null ? null : (int) $candidate->version,
            'candidate_status' => $candidate?->status ?? 'NONE',
            'catalog_families' => $catalogs,
            'question_count' => $questionCount,
            'diagnostic_checksum' => $checksum,
            'status' => 'PREVIEW_ONLY_BLOCKED',
            'blockers' => $blockers,
            'has_question_text' => false,
            'saved' => false,
            'binding_allowed' => false,
            'release_allowed' => false,
            'ai_generation_allowed' => false,
        ];
    }
}
