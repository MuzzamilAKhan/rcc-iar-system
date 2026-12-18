<?php

namespace App\Http\Controllers;

use App\Services\Ccr\CcrQuestionnaireReleaseMatrix;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Admin-only GET, no action that can authorize a questionnaire. */
final class CcrQuestionnaireReleaseMatrixController
{
    public function __invoke(Request $request, int $id, CcrQuestionnaireReleaseMatrix $matrix): View
    {
        abort_unless($request->user()->is_active && $request->user()->hasRole('super-admin'), 403);
        $report = $matrix->inspect($id);
        return view('ccr.questionnaire-release-matrix', compact('report'));
    }
}
