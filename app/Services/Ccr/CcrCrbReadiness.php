<?php

namespace App\Services\Ccr;

use Illuminate\Support\Facades\DB;

/** Preview only: no votes, CRB approval, implementation or market release. */
final class CcrCrbReadiness
{
    public function inspect(int $ccrId): array
    {
        $ccr = DB::table('change_control_records')->where('id', $ccrId)->first();
        abort_if(!$ccr, 404);
        $report = app(CcrApprovalReadiness::class)->inspect($ccrId);
        $qa = DB::table('ccr_qa_preapprovals')->where('change_control_record_id', $ccrId)->first();
        $board = DB::table('ccr_crb_boards')->where('change_control_record_id', $ccrId)->first();
        $members = $board ? DB::table('ccr_crb_members')->where('board_id', $board->id)->get() : collect();
        $issues = [];
        if ($ccr->status !== 'draft') $issues[] = 'CCR state is not supported by this governance foundation.';
        if ($report['blocker_count'] > 0) $issues[] = 'Preliminary assessment blockers remain: '.$report['blocker_count'].'.';
        if (!$qa || $qa->status !== 'preapproved') {
            $issues[] = 'Valid independent QA pre-approval is missing.';
        } else {
            if (!$qa->snapshot_hash || !hash_equals($qa->snapshot_hash, app(CcrQaSnapshot::class)->hash($ccrId))) {
                $issues[] = 'QA pre-approval is stale; substantive assessment data changed.';
            }
            $reviewer = DB::table('users')->where('id', $qa->reviewer_user_id)->first();
            if (!$reviewer || !$reviewer->is_active || !\App\Models\User::find($qa->reviewer_user_id)?->hasRole('qa-reviewer')) {
                $issues[] = 'QA reviewer is no longer eligible.';
            }
        }
        if (!$board) {
            $issues[] = 'CRB board configuration is missing.';
        } else {
            $count = 0;
            foreach ($members as $member) {
                $user = \App\Models\User::find($member->user_id);
                if (!$user || !$user->is_active || !$user->hasRole('crb-member') || (int)$user->id === (int)$ccr->created_by || ($qa && (int)$user->id === (int)$qa->reviewer_user_id)) {
                    $issues[] = 'CRB membership eligibility must be rechecked for member #'.$member->user_id.'.';
                } else {
                    $count++;
                }
            }
            if ($count < $board->required_quorum) $issues[] = 'Eligible CRB members below configured quorum ('.$count.'/'.$board->required_quorum.').';
        }
        // A zero issue count is ONLY candidate completeness, never authorization.
        return ['assessment' => $report, 'qa' => $qa, 'board' => $board, 'members' => $members, 'issues' => $issues, 'candidate_complete' => count($issues) === 0];
    }
}
