<?php

namespace App\Services\Ccr;

use Illuminate\Support\Facades\DB;

/** CCR14: fictional metadata only; never a verified citation, AI permission or release. */
final class CcrSyntheticCitationBinding
{
    public function candidates(object $claim, object $assignment): array
    {
        if ($claim->status !== 'metadata_checked' || $claim->source_class !== 'synthetic_test_reference') return [];
        $candidates = DB::table('ccr_kb_synthetic_excerpts as e')
            ->join('ccr_kb_document_versions as d', 'd.id', '=', 'e.kb_version_id')
            ->where('e.locator', $claim->locator)
            ->where('e.jurisdiction', strtolower($claim->jurisdiction))
            ->where('d.jurisdiction', strtolower($claim->jurisdiction))
            ->where('d.source_revision', $claim->source_revision)
            ->where('d.area_code', $assignment->area_code)
            ->where('e.area_code', $assignment->area_code)
            ->where('d.status', 'technically_reviewed')
            ->where('e.status', 'metadata_checked')
            ->whereRaw('d.version = (select max(v.version) from ccr_kb_document_versions v where v.document_code = d.document_code)')
            ->select('e.id', 'e.kb_version_id', 'e.locator', 'e.excerpt_text', 'e.content_sha256', 'e.jurisdiction', 'e.area_code', 'd.document_code', 'd.version', 'd.source_revision')
            ->limit(3)->get();
        // Fail closed if ANY metadata-matching source has a bad checksum.
        if ($candidates->contains(fn ($e) => !hash_equals((string)$e->content_sha256, hash('sha256', (string)$e->excerpt_text)))) return [];
        return $candidates->all();
    }

    public function fingerprint(array $fields): string
    {
        return hash('sha256', json_encode($fields, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
    }

    public function fields(object $row): array
    {
        $keys = ['draft_id','claim_id','excerpt_id','kb_version_id','document_code','document_version','claim_slot','reference_code','source_revision','jurisdiction','area_code','locator','source_sha256'];
        $out = [];
        foreach ($keys as $key) $out[$key] = $row->$key;
        return $out;
    }

    public function status(object $row): array
    {
        $reasons = [];
        if (!hash_equals((string)$row->snapshot_sha256, $this->fingerprint($this->fields($row)))) $reasons[] = 'SNAPSHOT_INTEGRITY_MISMATCH';
        $claim = DB::table('ccr_ai_evidence_claims')->where('id', $row->claim_id)->first();
        if (!$claim || (int)$claim->draft_id !== (int)$row->draft_id || $claim->status !== 'metadata_checked'
            || $claim->claim_slot !== $row->claim_slot || $claim->reference_code !== $row->reference_code
            || $claim->source_revision !== $row->source_revision || $claim->jurisdiction !== $row->jurisdiction
            || $claim->locator !== $row->locator) $reasons[] = 'CLAIM_REFERENCE_CHANGED';
        $doc = DB::table('ccr_kb_document_versions')->where('id', $row->kb_version_id)->first();
        if (!$doc || $doc->status !== 'technically_reviewed' || $doc->document_code !== $row->document_code
            || (int)$doc->version !== (int)$row->document_version || $doc->source_revision !== $row->source_revision
            || (int)DB::table('ccr_kb_document_versions')->where('document_code', $row->document_code)->max('version') !== (int)$row->document_version) $reasons[] = 'STALE_OR_INVALID_SOURCE_VERSION';
        $excerpt = DB::table('ccr_kb_synthetic_excerpts')->where('id', $row->excerpt_id)->first();
        if (!$excerpt || (int)$excerpt->kb_version_id !== (int)$row->kb_version_id || $excerpt->status !== 'metadata_checked'
            || $excerpt->locator !== $row->locator || !hash_equals((string)$row->source_sha256, (string)$excerpt->content_sha256)
            || !hash_equals((string)$row->source_sha256, hash('sha256', (string)$excerpt->excerpt_text))) $reasons[] = 'SOURCE_INTEGRITY_OR_REVIEW_CHANGED';
        $assignment = DB::table('ccr_ai_assessment_drafts as a')->join('ccr_sme_assignments as s','s.id','=','a.ccr_sme_assignment_id')->where('a.id',$row->draft_id)->value('s.area_code');
        if ($assignment !== $row->area_code || ($doc && $doc->area_code !== $row->area_code)
            || ($doc && strtoupper($doc->jurisdiction) !== strtoupper($row->jurisdiction))) $reasons[] = 'SCOPE_MISMATCH';
        return ['state' => $reasons ? 'BLOCKED' : ($row->status === 'metadata_checked' ? 'SYNTHETIC_METADATA_ONLY' : 'PENDING_METADATA_REVIEW'),
            'reasons' => array_values(array_unique($reasons))];
    }
}
