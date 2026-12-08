<?php

namespace App\Http\Controllers;

use App\Services\Ccr\CcrAuthorizationGovernanceReadiness;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** CCR6F.1: authorized GET-only governance preview. */
final class CcrAuthorizationGovernanceReadinessController
{
    public function __invoke(Request $request, int $id, CcrAuthorizationGovernanceReadiness $readiness): View
    {
        $ccr = DB::table('change_control_records')->where('id', $id)->first();
        abort_if(!$ccr, 404);
        abort_unless($request->user()->hasRole('super-admin') ||
            (int) $ccr->created_by === (int) $request->user()->id, 403);

        $report = $readiness->inspect($id);
        return view('ccr.authorization-governance-readiness', compact('ccr', 'report'));
    }
}
