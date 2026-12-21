<?php

namespace App\Services\Ccr;

use Illuminate\Support\Facades\DB;

/** Local synthetic plaintext only: ephemeral passage provenance; never releases a source or authorizes AI. */
final class CcrSyntheticPassageManifest
{
    public function build(object $doc, ?object $gate, ?object $record, CcrPrivateSyntheticFile $files): array
    {
        $blockers = [
            'REAL_SOURCE_AUTHENTICITY_NOT_VERIFIED',
            'LICENSING_AND_AI_ACCESS_NOT_AUTHORIZED',
            'PRODUCTION_RETRIEVAL_DISABLED',
        ];
        $result = ['state' => 'BLOCKED', 'blockers' => $blockers, 'passages' => [],
            'manifest_sha256' => null, 'source_sha256' => $record->plaintext_sha256 ?? null,
            'real_verified_citations' => 0, 'external_ai_enabled' => false];
        if (!$record || !$gate) return $this->blocked($result, 'MISSING_STORED_SYNTHETIC_SOURCE_OR_PREFLIGHT');
        if ($record->status !== 'stored_synthetic') return $this->blocked($result, 'SOURCE_REVOKED_OR_NOT_STORED');
        if ($doc->status !== 'technically_reviewed' ||
            (int)$doc->version !== (int)DB::table('ccr_kb_document_versions')->where('document_code',$doc->document_code)->max('version')) {
            return $this->blocked($result, 'SOURCE_VERSION_NOT_CURRENT_TECHNICALLY_REVIEWED');
        }
        if ($gate->status !== 'metadata_checked' || (int)$record->intake_gate_id !== (int)$gate->id ||
            app(CcrSourceIntakeGate::class)->report($doc, $gate)['preflight'] !== 'METADATA_CHECKED_ONLY') {
            return $this->blocked($result, 'SOURCE_PREFLIGHT_INTEGRITY_OR_REVIEW_INVALID');
        }
        $check = $files->read($record);
        if ($check['state'] !== 'SYNTHETIC_INTEGRITY_MATCH' || !is_string($check['text'])) {
            return $this->blocked($result, 'SOURCE_CIPHERTEXT_OR_PLAINTEXT_INTEGRITY_INVALID');
        }
        $text = $check['text'];
        try { $files->validateText($text); }
        catch (\Throwable $e) { return $this->blocked($result, 'SOURCE_SYNTHETIC_CONTENT_INVALID'); }

        // Stable, conservative splitting on line breaks and sentence boundaries.
        $parts = preg_split('/(?<=[.!?])\s+|\r?\n+/', trim($text));
        $segments = [];
        foreach ($parts ?: [] as $part) {
            $part = trim($part);
            if ($part === '') continue;
            // Keep a long synthetic sentence intact (no invented citation locations).
            if (strlen($part) > 800) return $this->blocked($result, 'PASSAGE_TOO_LONG');
            $segments[] = $part;
            if (count($segments) > 16) return $this->blocked($result, 'PASSAGE_LIMIT_EXCEEDED');
        }
        if (!$segments) return $this->blocked($result, 'NO_EXTRACTABLE_SYNTHETIC_PASSAGES');
        $passages = [];
        foreach ($segments as $i => $segment) {
            $passages[] = [
                'locator' => sprintf('TEST-PASSAGE-%03d', $i + 1),
                'sha256' => hash('sha256', $segment),
                'bytes' => strlen($segment),
                'text' => $segment,
            ];
        }
        $signature = [
            'file_id' => (int)$record->id,
            'kb_version_id' => (int)$doc->id,
            'document_code' => $doc->document_code,
            'version' => (int)$doc->version,
            'source_revision' => $doc->source_revision,
            'jurisdiction' => $doc->jurisdiction,
            'area_code' => $doc->area_code,
            'source_sha256' => $record->plaintext_sha256,
            'passages' => array_map(fn($p) => [$p['locator'], $p['sha256'], $p['bytes']], $passages),
        ];
        $result['state'] = 'SYNTHETIC_PASSAGES_AVAILABLE';
        $result['passages'] = $passages;
        $result['manifest_sha256'] = hash('sha256', json_encode($signature, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
        return $result;
    }

    private function blocked(array $result, string $reason): array
    {
        $result['blockers'][] = $reason;
        return $result;
    }
}
