<?php

namespace App\Http\Controllers;

use App\Services\Ccr\CcrPrivateSyntheticFile;
use App\Services\Ccr\CcrSourceIntakeGate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\View\View;

final class CcrPrivateSyntheticFileController
{
    private function admin(Request $request): bool
    {
        return (bool) ($request->user()->is_active && $request->user()->hasRole('super-admin'));
    }

    private function audit(int $actor, int $id, string $action, string $status): void
    {
        $now = now('UTC');
        DB::table('audit_logs')->insert([
            'actor_user_id' => $actor, 'entity_type' => 'ccr_private_synthetic_file', 'entity_id' => $id,
            'action' => $action, 'old_values' => null,
            'new_values' => json_encode(['status' => $status], JSON_THROW_ON_ERROR),
            'created_at' => $now, 'updated_at' => $now,
        ]);
    }

    private function context(int $versionId): array
    {
        $doc = DB::table('ccr_kb_document_versions')->where('id', $versionId)->first();
        abort_if(!$doc, 404);
        $gate = DB::table('ccr_source_intake_gates')->where('kb_version_id', $versionId)->first();
        $record = DB::table('ccr_private_synthetic_files')->where('kb_version_id', $versionId)->first();
        return [$doc, $gate, $record];
    }

    public function show(Request $request, int $versionId, CcrPrivateSyntheticFile $files, CcrSourceIntakeGate $gates): View
    {
        $files->localOnly();
        [$doc, $gate, $record] = $this->context($versionId);
        $admin = $this->admin($request);
        $qa = $gate && $request->user()->is_active && $request->user()->hasRole('qa-reviewer')
            && (int) $gate->reviewer_user_id === (int) $request->user()->id;
        abort_unless($admin || $qa, 403);
        $gateReport = $gates->report($doc, $gate);
        // Expose decrypted fictional text only to Admin or its assigned QA, never to SME/AI.
        $integrity = $record ? $files->read($record) : ['state' => 'NOT_STORED', 'text' => null];
        return view('ccr.private-synthetic-file', compact('doc', 'gate', 'record', 'admin', 'qa', 'gateReport', 'integrity'));
    }

    public function store(Request $request, int $versionId, CcrPrivateSyntheticFile $files, CcrSourceIntakeGate $gates): RedirectResponse
    {
        $files->localOnly();
        abort_unless($this->admin($request), 403);
        $data = Validator::make($request->all(), [
            'synthetic_file' => ['required', 'file', 'max:4', 'mimes:txt'],
            'synthetic_only_confirmed' => ['accepted'],
        ])->validate();
        $uploaded = $data['synthetic_file'];
        // No original filename or user-provided path is persisted.
        $plain = file_get_contents($uploaded->getRealPath());
        if ($plain === false) abort(422);
        $files->validateText($plain);
        $path = 'fictional/'.bin2hex(random_bytes(20)).'.sealed';
        $wrote = false;
        try {
            DB::transaction(function () use ($request, $versionId, $files, $gates, $plain, $path, &$wrote) {
                $doc = DB::table('ccr_kb_document_versions')->where('id', $versionId)->lockForUpdate()->first();
                abort_if(!$doc, 404);
                $gate = DB::table('ccr_source_intake_gates')->where('kb_version_id', $versionId)->lockForUpdate()->first();
                abort_unless($gate && $gate->status === 'metadata_checked' && $doc->status === 'technically_reviewed'
                    && $gates->report($doc, $gate)['preflight'] === 'METADATA_CHECKED_ONLY', 409);
                abort_if(DB::table('ccr_private_synthetic_files')->where('kb_version_id', $versionId)->exists(), 409);
                $files->store($path, $plain);
                $wrote = true;
                $now = now('UTC');
                $id = DB::table('ccr_private_synthetic_files')->insertGetId([
                    'kb_version_id' => $versionId, 'intake_gate_id' => $gate->id,
                    'storage_path' => $path, 'plaintext_sha256' => hash('sha256', $plain),
                    'plaintext_bytes' => strlen($plain), 'status' => 'stored_synthetic',
                    'created_by_user_id' => $request->user()->id,
                    'created_at' => $now, 'updated_at' => $now,
                ]);
                $this->audit((int) $request->user()->id, $id, 'ccr.synthetic_file.stored', 'stored_synthetic');
            });
        } catch (\Throwable $e) {
            if ($wrote) Storage::disk('ccr17_synthetic')->delete($path);
            throw $e;
        }
        return redirect()->route('ccr.synthetic-file.show', $versionId)
            ->with('success', 'Invented TEST text encrypted on the private disk. No real source access or AI use authorized.');
    }

    public function revoke(Request $request, int $versionId, CcrPrivateSyntheticFile $files): RedirectResponse
    {
        $files->localOnly();
        abort_unless($this->admin($request), 403);
        DB::transaction(function () use ($request, $versionId) {
            $record = DB::table('ccr_private_synthetic_files')->where('kb_version_id', $versionId)->lockForUpdate()->first();
            abort_if(!$record, 404);
            abort_unless($record->status === 'stored_synthetic', 409);
            DB::table('ccr_private_synthetic_files')->where('id', $record->id)->update([
                'status' => 'revoked', 'revoked_by_user_id' => $request->user()->id,
                'revoked_at' => now('UTC'), 'updated_at' => now('UTC'),
            ]);
            $this->audit((int) $request->user()->id, (int) $record->id, 'ccr.synthetic_file.revoked', 'revoked');
        });
        // Immediate access revocation. Encrypted disk-object lifecycle is an operator policy decision.
        return redirect()->route('ccr.synthetic-file.show', $versionId)
            ->with('success', 'Synthetic object access revoked. No AI processing or source release.');
    }
}
