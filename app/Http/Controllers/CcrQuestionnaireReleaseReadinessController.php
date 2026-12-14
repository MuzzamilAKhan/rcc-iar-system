<?php

namespace App\Http\Controllers;

use App\Services\Ccr\CcrQuestionnaireReleaseReadiness;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Admin-only read-only advisory report, no approvals or releases. */
final class CcrQuestionnaireReleaseReadinessController
{
    public function __invoke(Request $request, int $id, CcrQuestionnaireReleaseReadiness $service): View
    {
        abort_unless($request->user()->is_active && $request->user()->hasRole('super-admin'), 403);
        $report = $service->inspect($id);
        return view('ccr.questionnaire-release-readiness', compact('report'));
    }
}
