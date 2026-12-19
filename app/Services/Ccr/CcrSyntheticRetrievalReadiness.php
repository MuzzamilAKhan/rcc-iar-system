<?php

namespace App\Services\Ccr;

use Illuminate\Support\Facades\DB;

/** CCR13 diagnostic only. Does not retrieve/expose excerpt bodies or authorize AI use. */
final class CcrSyntheticRetrievalReadiness
{
    public function forDraft(int $draftId): array
    {
        $draft = DB::table('ccr_ai_assessment_drafts')->where('id', $draftId)->first();
        abort_if(!$draft, 404);
        $assn = DB::table('ccr_sme_assignments')->where('id', $draft->ccr_sme_assignment_id)->first();
        abort_if(!$assn, 409);
        $claims = DB::table('ccr_ai_evidence_claims')->where('draft_id', $draftId)->orderBy('id')->get();
        $rows = [];
        $blockers = ['REAL_SOURCE_AUTHENTICITY_NOT_VERIFIED', 'LICENSE_AND_ACCESS_NOT_AUTHORIZED', 'EVIDENCE_GROUNDED_AI_NOT_ENABLED'];
        $matchedSlots = [];

        foreach ($claims as $claim) {
            $reasons = [];
            if ($claim->status !== 'metadata_checked') $reasons[] = 'CLAIM_METADATA_NOT_CHECKED';
            if ($claim->source_class !== 'synthetic_test_reference') $reasons[] = 'UNSUPPORTED_REFERENCE_CLASS';
            // Never query unapproved or nonlatest document bodies. Use exact metadata matching only.
            $candidates = DB::table('ccr_kb_synthetic_excerpts as e')
                ->join('ccr_kb_document_versions as d', 'd.id', '=', 'e.kb_version_id')
                ->where('e.locator', $claim->locator)
                ->where('e.jurisdiction', strtolower($claim->jurisdiction))
                ->where('d.source_revision', $claim->source_revision)
                ->where('d.area_code', $assn->area_code)
                ->where('d.status', 'technically_reviewed')
                ->where('e.status', 'metadata_checked')
                ->whereRaw('d.version = (select max(v.version) from ccr_kb_document_versions v where v.document_code = d.document_code)')
                ->select('e.id', 'e.excerpt_text', 'e.content_sha256', 'e.locator', 'd.document_code', 'd.version', 'd.source_revision', 'd.jurisdiction')
                ->limit(3)->get();
            $matching = $candidates->filter(fn ($e) => hash_equals((string) $e->content_sha256, hash('sha256', (string) $e->excerpt_text)))->values();
            if ($candidates->count() > $matching->count()) $reasons[] = 'SOURCE_INTEGRITY_MISMATCH';
            if ($matching->count() === 0) $reasons[] = 'NO_ELIGIBLE_SYNTHETIC_EXCERPT';
            if ($matching->count() > 1) $reasons[] = 'AMBIGUOUS_SOURCE_MATCH';
            if ($matching->count() === 1 && !$reasons) $matchedSlots[$claim->claim_slot] = true;
            $source = $matching->count() === 1 ? $matching->first() : null;
            $rows[] = [
                'claim_slot' => $claim->claim_slot, 'claim_status' => $claim->status,
                'reference_code' => $claim->reference_code, 'locator' => $claim->locator,
                'source_revision' => $claim->source_revision, 'jurisdiction' => $claim->jurisdiction,
                'candidate_count' => $matching->count(),
                'document_code' => $source?->document_code, 'document_version' => $source?->version,
                'sha_prefix' => $source ? substr((string) $source->content_sha256, 0, 16) : null,
                'status' => !$reasons ? 'SYNTHETIC_METADATA_MATCH_ONLY' : 'BLOCKED',
                'reasons' => array_values(array_unique($reasons)),
            ];
            foreach ($reasons as $reason) $blockers[] = $reason;
        }
        foreach (['human_rationale', 'human_actions'] as $slot) {
            if (!isset($matchedSlots[$slot])) $blockers[] = strtoupper($slot).'_WITHOUT_MATCHED_REFERENCE';
        }
        return [
            'draft_id' => $draftId,
            'area_code' => $assn->area_code,
            'rows' => $rows,
            'blockers' => array_values(array_unique($blockers)),
            'synthetic_metadata_matches' => count(array_filter($rows, fn ($r) => $r['status'] === 'SYNTHETIC_METADATA_MATCH_ONLY')),
            'real_verified_citations' => 0,
            'ai_eligible' => false,
            'evidence_state' => 'NO_VERIFIED_CITATIONS',
        ];
    }
}
