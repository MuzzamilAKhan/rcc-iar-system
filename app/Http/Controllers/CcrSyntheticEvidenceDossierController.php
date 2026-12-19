<?php

namespace App\Http\Controllers;

use App\Services\Ccr\CcrSyntheticEvidenceDossier;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Read-only Super Admin diagnostic; never exports source or human text. */
final class CcrSyntheticEvidenceDossierController
{
    public function __invoke(Request $request, int $draftId, CcrSyntheticEvidenceDossier $dossier): View
    {
        abort_unless($request->user()->is_active && $request->user()->hasRole('super-admin'), 403);
        $report = $dossier->forDraft($draftId);
        return view('ccr.ai-synthetic-evidence-dossier', compact('report'));
    }
}
