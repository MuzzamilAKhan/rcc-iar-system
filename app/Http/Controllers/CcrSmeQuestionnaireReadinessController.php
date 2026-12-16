<?php

namespace App\Http\Controllers;

use App\Services\Ccr\CcrSmeQuestionnaireReadiness;
use App\Services\Ccr\ImpactAreaCatalog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** Read-only, assignment-owner-only questionnaire readiness. */
final class CcrSmeQuestionnaireReadinessController
{
    public function __invoke(Request $request, int $assignmentId, CcrSmeQuestionnaireReadiness $readiness): View
    {
        $assignment = DB::table('ccr_sme_assignments as a')
            ->join('change_control_records as c', 'c.id', '=', 'a.change_control_record_id')
            ->where('a.id', $assignmentId)
            ->select('a.*', 'c.status as ccr_status', 'c.ccr_number')
            ->first();
        abort_if($assignment === null, 404);
        abort_unless($request->user()->is_active && (int) $assignment->assigned_to_user_id === (int) $request->user()->id, 403);
        abort_unless(DB::table('ccr_impact_decisions')->where('change_control_record_id', $assignment->change_control_record_id)
            ->where('area_code', $assignment->area_code)->where('decision', 'selected')->exists(), 409);
        $report = $readiness->inspect($assignment);
        // CCR8C: live, non-persisted candidate manifest; no question text or assignment binding.
        $manifest = app(\App\Services\Ccr\CcrSmeQuestionnaireSnapshotManifest::class)->inspect($assignment);
        $areaLabel = ImpactAreaCatalog::AREAS[$assignment->area_code] ?? $assignment->area_code;
        return view('ccr.sme-questionnaire-readiness', compact('assignment', 'report', 'areaLabel', 'manifest'));
    }
}
