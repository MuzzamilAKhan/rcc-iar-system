<?php

namespace App\Http\Controllers;

use App\Services\Ccr\CcrImplementationReadiness;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** CCR6D.2: scoped GET-only implementation readiness preview. */
final class CcrImplementationReadinessController
{
    public function __invoke(Request $request, int $actionId, CcrImplementationReadiness $service): View
    {
        $action = DB::table('ccr_actions as a')
            ->join('change_control_records as c', 'c.id', '=', 'a.change_control_record_id')
            ->where('a.id', $actionId)
            ->select('a.owner_user_id', 'c.created_by')
            ->first();
        abort_if(!$action, 404);
        $user = $request->user();
        abort_unless($user->hasRole('super-admin') ||
            (int) $user->id === (int) $action->created_by ||
            (int) $user->id === (int) $action->owner_user_id, 403);

        $report = $service->inspect($actionId);
        return view('ccr.implementation-readiness', compact('report'));
    }
}
