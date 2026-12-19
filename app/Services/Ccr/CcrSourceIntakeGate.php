<?php

namespace App\Services\Ccr;

use Illuminate\Support\Facades\DB;

/** Governance-preflight metadata only. It never enables document ingestion, retrieval or AI. */
final class CcrSourceIntakeGate
{
    public function report(object $document, ?object $record): array
    {
        $latest = (int) DB::table('ccr_kb_document_versions')->where('document_code', $document->document_code)->max('version');
        $blockers = [
            'SOURCE_AUTHENTICITY_NOT_VERIFIED',
            'LICENSING_DOCUMENTATION_NOT_VERIFIED',
            'SECURE_STORAGE_NOT_PROVISIONED',
            'AI_PROCESSING_CONTRACT_NOT_APPROVED',
            'NO_REAL_DOCUMENT_INGESTION',
            'AI_PROCESSING_DISABLED',
        ];
        if ($document->status !== 'technically_reviewed') $blockers[] = 'KB_METADATA_TECHNICAL_REVIEW_INCOMPLETE';
        if ((int) $document->version !== $latest) $blockers[] = 'SOURCE_VERSION_SUPERSEDED';
        if (!$record) $blockers[] = 'NO_SOURCE_INTAKE_REQUEST';
        elseif ($record->status !== 'metadata_checked') $blockers[] = 'INTAKE_METADATA_REVIEW_INCOMPLETE';
        if ($record && $record->request_sha256 !== $this->fingerprint($document, $record)) $blockers[] = 'REQUEST_METADATA_INTEGRITY_MISMATCH';
        return [
            'blockers' => array_values(array_unique($blockers)),
            'preflight' => $record && $record->status === 'metadata_checked' && $document->status === 'technically_reviewed'
                && (int) $document->version === $latest && $record->request_sha256 === $this->fingerprint($document, $record)
                    ? 'METADATA_CHECKED_ONLY' : 'INCOMPLETE',
            'real_file_intake_enabled' => false,
            'external_ai_enabled' => false,
            'source_authorized' => false,
        ];
    }

    public function fingerprint(object $doc, object $r): string
    {
        $fields = [
            'kb_version_id' => (int) $doc->id,
            'document_code' => $doc->document_code,
            'version' => (int) $doc->version,
            'source_revision' => $doc->source_revision,
            'jurisdiction' => $doc->jurisdiction,
            'area_code' => $doc->area_code,
            'purpose' => $r->purpose,
            'declared_rights' => $r->declared_rights,
            'handling_class' => $r->handling_class,
            'processing_boundary' => $r->processing_boundary,
            'storage_policy' => $r->storage_policy,
        ];
        return hash('sha256', json_encode($fields, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
    }
}
