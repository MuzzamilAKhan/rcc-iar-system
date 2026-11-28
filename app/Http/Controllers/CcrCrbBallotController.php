<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Ccr\CcrCrbReadiness;
use App\Services\Ccr\CcrQaSnapshot;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\View\View;

/** CCR6C.2: non-binding provisional CRB votes; no formal CRB authorization. */
final class CcrCrbBallotController
{
    private function context(int $id): array
    {
        $ccr = DB::table('change_control_records')->where('id', $id)->first();
        abort_if(!$ccr, 404);
        $board = DB::table('ccr_crb_boards')->where('change_control_record_id', $id)->first();
        abort_unless($board, 404);
        return [$ccr, $board];
    }

    private function fingerprint(int $ccrId, object $board, CcrQaSnapshot $snapshot): string
    {
        $qa = DB::table('ccr_qa_preapprovals')->where('change_control_record_id', $ccrId)->first();
        $memberIds = DB::table('ccr_crb_members')->where('board_id', $board->id)->orderBy('user_id')->pluck('user_id')->all();
        return hash('sha256', json_encode([
            'assessment' => $snapshot->hash($ccrId),
            'qa' => [$qa?->id, $qa?->status, $qa?->snapshot_hash, $qa?->decided_at],
            'board' => [$board->id, $board->required_quorum, $board->governance_policy, $board->status],
            'members' => $memberIds,
        ], JSON_THROW_ON_ERROR));
    }

    private function eligible(int $ccrId, object $ccr, object $board, User $user): bool
    {
        $qaId = DB::table('ccr_qa_preapprovals')->where('change_control_record_id', $ccrId)->value('reviewer_user_id');
        return $user->is_active && $user->hasRole('crb-member')
            && (int)$user->id !== (int)$ccr->created_by && (int)$user->id !== (int)$qaId
            && DB::table('ccr_crb_members')->where('board_id', $board->id)->where('user_id', $user->id)->exists();
    }

    private function audit(Request $request, int $ccrId, string $event, array $new): void
    {
        $now = now('UTC');
        DB::table('audit_logs')->insert([
            'actor_user_id' => $request->user()->id,
            'entity_type' => 'change_control_record', 'entity_id' => $ccrId,
            'action' => $event, 'old_values' => '{}',
            'new_values' => json_encode($new, JSON_THROW_ON_ERROR),
            'created_at' => $now, 'updated_at' => $now,
        ]);
    }

    private function ensureReady(int $id, CcrCrbReadiness $readiness): void
    {
        abort_unless($readiness->inspect($id)['candidate_complete'], 409,
            'CRB ballot blocked: assessment, valid QA pre-approval, or eligible quorum is incomplete.');
    }

    public function show(Request $request, int $id, CcrCrbReadiness $readiness, CcrQaSnapshot $snapshot): View
    {
        [$ccr, $board] = $this->context($id);
        $isMember = $this->eligible($id, $ccr, $board, $request->user());
        abort_unless($isMember || $request->user()->hasRole('super-admin') || (int)$ccr->created_by === (int)$request->user()->id, 403);
        $ballot = DB::table('ccr_crb_ballots')->where('board_id', $board->id)->first();
        $votes = $ballot ? DB::table('ccr_crb_votes as v')->join('users as u', 'u.id', '=', 'v.member_user_id')
            ->where('v.ballot_id', $ballot->id)->orderBy('v.id')
            ->get(['v.member_user_id', 'v.vote', 'v.rationale', 'u.name']) : collect();
        $report = $readiness->inspect($id);
        $stale = $ballot && !hash_equals($ballot->snapshot_hash, $this->fingerprint($id, $board, $snapshot));
        $hasVoted = $votes->contains('member_user_id', $request->user()->id);
        return view('ccr.crb-ballot', compact('ccr', 'board', 'ballot', 'votes', 'report', 'stale', 'isMember', 'hasVoted'));
    }

    public function open(Request $request, int $id, CcrCrbReadiness $readiness, CcrQaSnapshot $snapshot): RedirectResponse
    {
        abort_unless($request->user()->hasRole('super-admin'), 403);
        DB::transaction(function () use ($request, $id, $readiness, $snapshot) {
            $ccr = DB::table('change_control_records')->where('id', $id)->lockForUpdate()->first();
            abort_if(!$ccr, 404);
            abort_unless($ccr->status === 'draft', 409);
            $board = DB::table('ccr_crb_boards')->where('change_control_record_id', $id)->lockForUpdate()->first();
            abort_unless($board && $board->status === 'configuring', 409);
            abort_unless(!DB::table('ccr_crb_ballots')->where('board_id', $board->id)->exists(), 409, 'Ballot already opened.');
            $this->ensureReady($id, $readiness);
            $now = now('UTC');
            DB::table('ccr_crb_ballots')->insert([
                'board_id' => $board->id, 'opened_by_user_id' => $request->user()->id,
                'snapshot_hash' => $this->fingerprint($id, $board, $snapshot),
                'status' => 'open', 'opened_at' => $now, 'created_at' => $now, 'updated_at' => $now,
            ]);
            $this->audit($request, $id, 'ccr.crb.ballot_opened', ['board_id' => $board->id, 'policy' => $board->governance_policy, 'non_binding' => true]);
        });
        return redirect()->route('ccr.crb.ballot.show', $id)->with('success', 'Non-binding CRB ballot opened. No approval or implementation permission.');
    }

    public function vote(Request $request, int $id, CcrCrbReadiness $readiness, CcrQaSnapshot $snapshot): RedirectResponse
    {
        $data = Validator::make($request->all(), [
            'vote' => ['required', 'in:recommend,request_changes,oppose'],
            'rationale' => ['required', 'string', 'min:15', 'max:5000'],
        ])->validate();
        DB::transaction(function () use ($request, $id, $data, $readiness, $snapshot) {
            $ccr = DB::table('change_control_records')->where('id', $id)->lockForUpdate()->first();
            abort_if(!$ccr, 404);
            abort_unless($ccr->status === 'draft', 409);
            $board = DB::table('ccr_crb_boards')->where('change_control_record_id', $id)->lockForUpdate()->first();
            abort_unless($board, 409);
            abort_unless($this->eligible($id, $ccr, $board, $request->user()), 403);
            $ballot = DB::table('ccr_crb_ballots')->where('board_id', $board->id)->lockForUpdate()->first();
            abort_unless($ballot && $ballot->status === 'open', 409, 'No open CRB ballot.');
            $this->ensureReady($id, $readiness);
            abort_unless(hash_equals($ballot->snapshot_hash, $this->fingerprint($id, $board, $snapshot)), 409, 'Assessment package changed; CRB ballot is stale.');
            abort_unless(!DB::table('ccr_crb_votes')->where('ballot_id', $ballot->id)->where('member_user_id', $request->user()->id)->exists(), 409, 'CRB vote already recorded.');
            $now = now('UTC');
            DB::table('ccr_crb_votes')->insert([
                'ballot_id' => $ballot->id, 'member_user_id' => $request->user()->id,
                'vote' => $data['vote'], 'rationale' => trim($data['rationale']),
                'created_at' => $now, 'updated_at' => $now,
            ]);
            $this->audit($request, $id, 'ccr.crb.vote_recorded', ['ballot_id' => $ballot->id, 'vote' => $data['vote'], 'rationale' => trim($data['rationale']), 'non_binding' => true]);
        });
        return redirect()->route('ccr.crb.ballot.show', $id)->with('success', 'Individual CRB recommendation recorded. No approval granted.');
    }

    public function close(Request $request, int $id, CcrCrbReadiness $readiness, CcrQaSnapshot $snapshot): RedirectResponse
    {
        abort_unless($request->user()->hasRole('super-admin'), 403);
        DB::transaction(function () use ($request, $id, $readiness, $snapshot) {
            $ccr = DB::table('change_control_records')->where('id', $id)->lockForUpdate()->first();
            abort_if(!$ccr, 404);
            abort_unless($ccr->status === 'draft', 409);
            $board = DB::table('ccr_crb_boards')->where('change_control_record_id', $id)->lockForUpdate()->first();
            abort_unless($board, 409);
            $ballot = DB::table('ccr_crb_ballots')->where('board_id', $board->id)->lockForUpdate()->first();
            abort_unless($ballot && $ballot->status === 'open', 409);
            $this->ensureReady($id, $readiness);
            abort_unless(hash_equals($ballot->snapshot_hash, $this->fingerprint($id, $board, $snapshot)), 409, 'CRB ballot is stale.');
            $votes = DB::table('ccr_crb_votes')->where('ballot_id', $ballot->id)->get();
            abort_unless($votes->count() >= $board->required_quorum, 409, 'CRB vote quorum not reached.');
            // All votes must still be from eligible, distinct members.
            foreach ($votes as $vote) {
                $voter = User::find($vote->member_user_id);
                abort_unless($voter && $this->eligible($id, $ccr, $board, $voter), 409, 'CRB voter is no longer eligible.');
            }
            $recommendation = $votes->contains('vote', 'oppose') ? 'not_recommended'
                : ($votes->contains('vote', 'request_changes') ? 'changes_requested' : 'recommended');
            $now = now('UTC');
            DB::table('ccr_crb_ballots')->where('id', $ballot->id)->update([
                'status' => 'closed', 'recommendation' => $recommendation,
                'closed_by_user_id' => $request->user()->id, 'closed_at' => $now, 'updated_at' => $now,
            ]);
            $this->audit($request, $id, 'ccr.crb.recommendation_recorded', [
                'ballot_id' => $ballot->id, 'recommendation' => $recommendation,
                'vote_count' => $votes->count(), 'quorum' => $board->required_quorum, 'non_binding' => true,
            ]);
        });
        return redirect()->route('ccr.crb.ballot.show', $id)->with('success', 'Non-binding CRB recommendation recorded. NO implementation authorization.');
    }
}
