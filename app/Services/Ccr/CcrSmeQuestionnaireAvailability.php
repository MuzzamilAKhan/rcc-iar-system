<?php

namespace App\Services\Ccr;

use Illuminate\Support\Facades\DB;

/**
 * CCR8A: assignment-scoped advisory catalog availability, metadata only.
 * This deliberately never returns question text, source document identifiers,
 * version titles, audit contents, or individual evidence references to an SME.
 * Neither technical review nor evidence metadata verification is a release.
 */
final class CcrSmeQuestionnaireAvailability
{
    public function inspect(string $areaCode): array
    {
        $versions = DB::table('ccr_questionnaire_versions')
            ->where('area_code', $areaCode)
            ->select('id', 'status')
            ->get();

        $statusCounts = ['draft' => 0, 'submitted' => 0, 'reviewed' => 0, 'returned' => 0];
        foreach ($versions as $version) {
            if (array_key_exists($version->status, $statusCounts)) {
                ++$statusCounts[$version->status];
            }
        }

        // No rows from ccr_questionnaire_questions are queried or returned.
        return [
            'version_count' => $versions->count(),
            'status_counts' => $statusCounts,
            'catalog_status' => $versions->isEmpty() ? 'NO_CATALOG_VERSION' : 'UNRELEASED_VERSIONS_ONLY',
            'release_status' => 'NOT_RELEASED',
            'question_text_visible' => false,
            'questionnaire_binding_allowed' => false,
            'ai_generation_allowed' => false,
            'notice' => 'Catalog availability is advisory metadata only. No questionnaire version is formally released, assigned for SME use, or approved for AI. Continue using the existing starter screening workflow.',
        ];
    }
}
