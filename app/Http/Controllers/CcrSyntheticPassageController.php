<?php

namespace App\Http\Controllers;

use App\Services\Ccr\CcrPrivateSyntheticFile;
use App\Services\Ccr\CcrSyntheticPassageManifest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** Human-only restricted report. No API, export, AI provider or persistent plaintext. */
final class CcrSyntheticPassageController
{
    public function show(Request $request, int $versionId, CcrPrivateSyntheticFile $files, CcrSyntheticPassageManifest $manifest): View
    {
        $files->localOnly();
        $doc = DB::table('ccr_kb_document_versions')->where('id', $versionId)->first();
        abort_if(!$doc, 404);
        $gate = DB::table('ccr_source_intake_gates')->where('kb_version_id', $versionId)->first();
        $record = DB::table('ccr_private_synthetic_files')->where('kb_version_id', $versionId)->first();
        $user = $request->user();
        $admin = (bool)($user->is_active && $user->hasRole('super-admin'));
        $qa = (bool)($gate && $user->is_active && $user->hasRole('qa-reviewer') &&
            (int)$gate->reviewer_user_id === (int)$user->id);
        abort_unless($admin || $qa, 403);
        $report = $manifest->build($doc, $gate, $record, $files);
        $query = trim((string)$request->query('q', ''));
        $searchError = null;
        $visible = $report['passages'];
        if ($query !== '') {
            if (!preg_match('/\ATEST(?:[ A-Za-z0-9:.,_\/-]{0,72})\z/D', $query)) {
                $searchError = 'Only TEST-prefixed fictional search phrases are allowed.';
                $visible = [];
            } else {
                $visible = array_values(array_filter($visible, fn($p) => stripos($p['text'], $query) !== false));
            }
        }
        return view('ccr.synthetic-passages', compact('doc','report','query','visible','searchError','admin','qa'));
    }
}
