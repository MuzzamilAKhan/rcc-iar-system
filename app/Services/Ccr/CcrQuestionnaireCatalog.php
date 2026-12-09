<?php

namespace App\Services\Ccr;

use Illuminate\Support\Facades\DB;

/** CCR7A: metadata-and-question preview only. No activation, AI, or SME binding. */
final class CcrQuestionnaireCatalog
{
    public function inspect(): array
    {
        $versions = DB::table('ccr_questionnaire_versions')->orderBy('area_code')->orderByDesc('version')->get();
        $ids = $versions->pluck('id')->all();
        $questions = DB::table('ccr_questionnaire_questions')
            ->whereIn('questionnaire_version_id', $ids)
            ->orderBy('sort_order')->get()
            ->groupBy('questionnaire_version_id');

        $catalog = [];
        foreach (ImpactAreaCatalog::AREAS as $code => $label) {
            $items = [];
            foreach ($versions->where('area_code', $code) as $version) {
                $items[] = [
                    'version' => $version,
                    'questions' => $questions->get($version->id, collect())->all(),
                ];
            }
            $catalog[] = ['area_code' => $code, 'area_label' => $label, 'versions' => $items];
        }

        $unknownAreas = $versions->pluck('area_code')->diff(array_keys(ImpactAreaCatalog::AREAS))->unique()->values()->all();
        return [
            'areas' => $catalog,
            'unknown_areas' => $unknownAreas,
            'version_count' => $versions->count(),
            'question_count' => $questions->sum(static fn ($rows) => $rows->count()),
            'activation_allowed' => false,
            'ai_generation_allowed' => false,
            'notice' => 'Catalog entries are reference-only drafts. None are activated, assigned to SME assessments or approved for AI use. Source licensing, content approval, access scoping and version release remain separate tasks.',
        ];
    }
}
