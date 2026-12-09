<?php

namespace App\Http\Controllers;

use App\Services\Ccr\CcrQuestionnaireCatalog;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** CCR7A: restricted read-only draft catalog inspection. */
final class CcrQuestionnaireCatalogController
{
    public function __invoke(Request $request, CcrQuestionnaireCatalog $catalog): View
    {
        abort_unless($request->user()->hasRole('super-admin'), 403);
        $report = $catalog->inspect();
        return view('ccr.questionnaire-catalog', compact('report'));
    }
}
