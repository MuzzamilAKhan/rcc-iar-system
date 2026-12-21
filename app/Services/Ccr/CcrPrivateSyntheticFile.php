<?php

namespace App\Services\Ccr;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/** CCR17 local synthetic TXT only. Never authorizes genuine regulated content or AI retrieval. */
final class CcrPrivateSyntheticFile
{
    public function localOnly(): void
    {
        abort_unless(app()->environment(['local', 'testing']), 403, 'Synthetic storage is disabled outside local/testing.');
    }

    public function validateText(string $text): void
    {
        // Strict allowlist deliberately excludes arbitrary documents, Unicode and URLs.
        if (strlen($text) < 40 || strlen($text) > 4096 ||
            !str_starts_with($text, 'TEST: ') ||
            !preg_match('/\A[\x20-\x7E\r\n]+\z/D', $text) ||
            preg_match('~https?://|www\.|@|-----BEGIN|AKIA[0-9A-Z]{16}~i', $text)) {
            throw ValidationException::withMessages([
                'synthetic_file' => 'Only invented TEST: text (40–4096 ASCII bytes; no URLs, emails or secrets) is permitted.',
            ]);
        }
    }

    public function store(string $path, string $text): void
    {
        $encrypted = Crypt::encryptString($text);
        $stored = Storage::disk('ccr17_synthetic')->put($path, $encrypted);
        if ($stored !== true) throw new \RuntimeException('Encrypted synthetic file write failed.');
    }

    public function read(object $record): array
    {
        if ($record->status !== 'stored_synthetic') return ['state' => 'REVOKED', 'text' => null];
        $disk = Storage::disk('ccr17_synthetic');
        if (!$disk->exists($record->storage_path)) return ['state' => 'MISSING_ENCRYPTED_OBJECT', 'text' => null];
        try {
            $plain = Crypt::decryptString($disk->get($record->storage_path));
        } catch (\Throwable $e) {
            return ['state' => 'DECRYPTION_FAILED', 'text' => null];
        }
        if (strlen($plain) !== (int) $record->plaintext_bytes ||
            !hash_equals($record->plaintext_sha256, hash('sha256', $plain))) {
            return ['state' => 'INTEGRITY_MISMATCH', 'text' => null];
        }
        return ['state' => 'SYNTHETIC_INTEGRITY_MATCH', 'text' => $plain];
    }
}
