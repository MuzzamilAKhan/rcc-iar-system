<?php

namespace App\Services\Ccr;

use Illuminate\Support\Facades\DB;

/** Synthetic metadata coverage only; never changes evidence_state or determines authenticity. */
final class CcrAiEvidenceCoverage
{
    public function forDraft(int $draftId): array
    {
        $items = DB::table('ccr_ai_evidence_claims')->where('draft_id', $draftId)->orderBy('id')->get();
        $slots = ['human_rationale', 'human_actions'];
        $coverage = [];
        foreach ($slots as $slot) {
            $subset = $items->where('claim_slot', $slot);
            $coverage[$slot] = [
                'references' => $subset->count(),
                'metadata_checked' => $subset->where('status', 'metadata_checked')->count(),
                'has_open_review' => $subset->where('status', 'submitted')->count() > 0,
                'status' => $subset->isEmpty() ? 'NO_REFERENCE' : ($subset->where('status','metadata_checked')->isNotEmpty() ? 'SYNTHETIC_METADATA_ONLY' : 'UNREVIEWED_SYNTHETIC_REFERENCE'),
            ];
        }
        return [
            'items' => $items,
            'coverage' => $coverage,
            'state' => 'NO_VERIFIED_CITATIONS',
            'blockers' => array_values(array_merge(
                count(array_filter($coverage, fn ($entry) => $entry['references'] === 0)) ? ['UNMAPPED_HUMAN_CLAIM_SLOTS'] : [],
                ['REAL_SOURCE_AUTHENTICITY_NOT_VERIFIED','LICENSE_AND_ACCESS_NOT_AUTHORIZED','EVIDENCE_GROUNDED_AI_NOT_ENABLED']
            )),
        ];
    }
}
