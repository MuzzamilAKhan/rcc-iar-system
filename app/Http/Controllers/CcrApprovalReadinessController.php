<?php

namespace App\Http\Controllers;

use App\Services\Ccr\CcrApprovalReadiness;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** CCR6A: authorization-scoped read-only preview; no state changes or approvals. */
final class CcrApprovalReadinessController
{
    public function __invoke(Request $request, int $id, CcrApprovalReadiness $readiness): View
    {
        $ccr = DB::table('change_control_records')->where('id', $id)->first();
        abort_if(!$ccr, 404);
        abort_unless((int)$ccr->created_by === (int)$request->user()->id || $request->user()->hasRole('super-admin'), 403);
        $report = $readiness->inspect($id);
        return view('ccr.approval-readiness', compact('ccr','report'));
    }
}
