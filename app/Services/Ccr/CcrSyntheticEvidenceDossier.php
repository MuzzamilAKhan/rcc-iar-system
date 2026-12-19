<?php

namespace App\Services\Ccr;

use App\Services\Ccr\CcrSyntheticCitationBinding;
use Illuminate\Support\Facades\DB;

/** CCR15: deterministic, read-only synthetic metadata dossier; not a released evidence package. */
final class CcrSyntheticEvidenceDossier
{
    public function forDraft(int $draftId): array
    {
        $draft = DB::table('ccr_ai_assessment_drafts')->where('id', $draftId)->first();
        abort_if(!$draft, 404);
        $assignment = DB::table('ccr_sme_assignments')->where('id', $draft->ccr_sme_assignment_id)->first();
        abort_if(!$assignment, 409);
        $claims = DB::table('ccr_ai_evidence_claims')->where('draft_id', $draftId)->orderBy('id')->get();
        $snapshots = DB::table('ccr_synthetic_citation_snapshots')->where('draft_id', $draftId)->orderBy('id')->get();
        $binding = app(CcrSyntheticCitationBinding::class);
        $byClaim = $snapshots->keyBy('claim_id');
        $slots = ['human_rationale', 'human_actions'];
        $blockers = ['REAL_SOURCE_AUTHENTICITY_NOT_VERIFIED', 'LICENSE_AND_ACCESS_NOT_AUTHORIZED', 'EVIDENCE_GROUNDED_AI_NOT_ENABLED', 'NOT_A_RELEASED_EVIDENCE_PACKAGE'];
        $humanComplete = in_array($draft->human_answer, ['yes','no','uncertain'], true)
            && in_array($draft->human_conclusion, ['potential_impact','no_impact','further_assessment'], true)
            && mb_strlen(trim((string) $draft->human_rationale)) >= 30
            && mb_strlen(trim((string) $draft->human_actions)) >= 10
            && mb_strlen(trim((string) $draft->human_notes)) >= 15;
        if (!$humanComplete) $blockers[] = 'HUMAN_ASSESSMENT_INCOMPLETE';
        if (!in_array($draft->status, ['submitted','reviewed'], true)) $blockers[] = 'HUMAN_DRAFT_NOT_SUBMITTED_FOR_REVIEW';
        if ($draft->status !== 'reviewed') $blockers[] = 'INDEPENDENT_DRAFT_TECHNICAL_REVIEW_NOT_COMPLETE';
        $rows = [];
        $goodSlots = [];
        $manifest = [];
        foreach ($claims as $claim) {
            $snapshot = $byClaim->get($claim->id);
            $state = $snapshot ? $binding->status($snapshot) : null;
            $reasons = [];
            if (!in_array($claim->claim_slot, $slots, true)) $reasons[] = 'UNKNOWN_CLAIM_SLOT';
            if ($claim->status !== 'metadata_checked') $reasons[] = 'CLAIM_METADATA_NOT_CHECKED';
            if (!$snapshot) $reasons[] = 'SNAPSHOT_MISSING';
            else {
                if ($snapshot->status !== 'metadata_checked') $reasons[] = 'SNAPSHOT_METADATA_NOT_CHECKED';
                foreach ($state['reasons'] as $reason) $reasons[] = $reason;
                if ($state['state'] !== 'SYNTHETIC_METADATA_ONLY') $reasons[] = 'SNAPSHOT_NOT_CURRENTLY_CONSISTENT';
            }
            $reasons = array_values(array_unique($reasons));
            if (!$reasons) $goodSlots[$claim->claim_slot] = true;
            foreach ($reasons as $reason) $blockers[] = $reason;
            $rows[] = [
                'slot' => $claim->claim_slot, 'reference' => $claim->reference_code,
                'locator' => $claim->locator, 'claim_review' => $claim->status,
                'snapshot_id' => $snapshot?->id, 'snapshot_review' => $snapshot?->status,
                'family' => $snapshot?->document_code, 'version' => $snapshot?->document_version,
                'source_sha_prefix' => $snapshot ? substr($snapshot->source_sha256,0,16) : null,
                'state' => !$reasons ? 'SYNTHETIC_METADATA_ONLY' : 'BLOCKED', 'reasons' => $reasons,
            ];
            $manifest[] = [
                'claim_id' => (int) $claim->id, 'slot' => $claim->claim_slot,
                'reference' => $claim->reference_code, 'locator' => $claim->locator,
                'claim_status' => $claim->status,
                'snapshot_id' => $snapshot?->id, 'snapshot_status' => $snapshot?->status,
                'snapshot_sha256' => $snapshot?->snapshot_sha256,
                'live_source_state' => $state['state'] ?? 'MISSING',
                'live_source_reasons' => $state['reasons'] ?? ['SNAPSHOT_MISSING'],
            ];
        }
        foreach ($slots as $slot) {
            $slotClaims = $claims->where('claim_slot', $slot);
            if ($slotClaims->isEmpty()) $blockers[] = strtoupper($slot).'_CLAIM_MISSING';
            if (!isset($goodSlots[$slot])) $blockers[] = strtoupper($slot).'_WITHOUT_CHECKED_CURRENT_SNAPSHOT';
        }
        // A claim may have multiple mappings; all claims must be checked to avoid hiding unsupported ones.
        $technicalCoverage = count($rows)>0 && count(array_filter($rows, fn ($r) => $r['state'] !== 'SYNTHETIC_METADATA_ONLY'))===0
            && count($goodSlots)===count($slots);
        $manifestPayload = [
            'schema' => 'CCR15-SYNTHETIC-DOSSIER-V1', 'draft_id' => $draftId,
            'draft_status' => $draft->status, 'draft_updated_at' => (string)$draft->updated_at,
            'area_code' => $assignment->area_code, 'human_complete' => $humanComplete,
            'human_answer' => $draft->human_answer, 'human_conclusion' => $draft->human_conclusion,
            'human_revision_sha256' => hash('sha256', json_encode([
                (string)$draft->human_rationale, (string)$draft->human_actions, (string)$draft->human_notes,
            ], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)),
            'reviewed_by_user_id' => $draft->reviewed_by_user_id, 'reviewed_at' => (string)$draft->reviewed_at,
            'manifest' => $manifest,
        ];
        $fingerprint = hash('sha256', json_encode($manifestPayload, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
        return [
            'draft_id' => $draftId, 'draft_status' => $draft->status, 'area_code' => $assignment->area_code,
            'human_complete' => $humanComplete, 'technical_coverage' => $technicalCoverage,
            'human_review_recorded' => $draft->status === 'reviewed',
            'rows' => $rows, 'claim_count' => $claims->count(), 'snapshot_count' => $snapshots->count(),
            'checked_current' => count(array_filter($rows, fn ($r) => $r['state']==='SYNTHETIC_METADATA_ONLY')),
            'fingerprint' => $fingerprint, 'manifest' => $manifestPayload,
            'blockers' => array_values(array_unique($blockers)),
            'real_verified_citations' => 0, 'ai_eligible' => false, 'release_authorized' => false,
            'evidence_state' => 'NO_VERIFIED_CITATIONS',
        ];
    }
}
