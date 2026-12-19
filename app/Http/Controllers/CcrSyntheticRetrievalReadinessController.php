<?php

namespace App\Http\Controllers;

use App\Services\Ccr\CcrSyntheticRetrievalReadiness;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** Super Admin only, read-only diagnostic. No source content or external model access. */
final class CcrSyntheticRetrievalReadinessController
{
    public function __invoke(Request $request, int $draftId, CcrSyntheticRetrievalReadiness $readiness): View
    {
        abort_unless($request->user()->is_active && $request->user()->hasRole('super-admin'), 403);
        $draft = DB::table('ccr_ai_assessment_drafts')->where('id', $draftId)->first();
        abort_if(!$draft, 404);
        $report = $readiness->forDraft($draftId);
        return view('ccr.ai-synthetic-retrieval-readiness', compact('draft', 'report'));
    }
}
