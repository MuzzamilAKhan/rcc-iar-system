<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Ccr\CcrCrbReadiness;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\View\View;

/** CCR6C.1: scoped governance configuration only. NO voting or approval endpoints. */
final class CcrCrbGovernanceController
{
    private function record(int $id): object
    {
        $ccr = DB::table('change_control_records')->where('id', $id)->first();
        abort_if(!$ccr, 404);
        return $ccr;
    }

    private function audit(Request $request, int $id, string $event, array $data): void
    {
        $now = now('UTC');
        DB::table('audit_logs')->insert([
            'actor_user_id' => $request->user()->id,
            'entity_type' => 'change_control_record', 'entity_id' => $id,
            'action' => $event, 'old_values' => json_encode([], JSON_THROW_ON_ERROR),
            'new_values' => json_encode($data, JSON_THROW_ON_ERROR),
            'created_at' => $now, 'updated_at' => $now,
        ]);
    }

    public function show(Request $request, int $id, CcrCrbReadiness $readiness): View
    {
        $ccr = $this->record($id);
        $board = DB::table('ccr_crb_boards')->where('change_control_record_id', $id)->first();
        $isMember = $board && DB::table('ccr_crb_members')->where('board_id', $board->id)->where('user_id', $request->user()->id)->exists() && $request->user()->hasRole('crb-member');
        abort_unless($request->user()->hasRole('super-admin') || (int)$ccr->created_by === (int)$request->user()->id || $isMember, 403);
        $report = $readiness->inspect($id);
        $memberNames = $board ? DB::table('ccr_crb_members as m')->join('users as u', 'u.id', '=', 'm.user_id')->where('m.board_id', $board->id)->orderBy('m.id')->get(['m.user_id', 'u.name', 'u.is_active']) : collect();
        $candidates = $request->user()->hasRole('super-admin') ? User::role('crb-member')->where('is_active', true)->where('id', '!=', $ccr->created_by)->orderBy('name')->get(['id','name']) : collect();
        return view('ccr.crb-governance', compact('ccr','board','report','memberNames','candidates'));
    }

    public function queue(Request $request): View
    {
        abort_unless($request->user()->hasRole('crb-member'), 403);
        $items = DB::table('ccr_crb_members as m')->join('ccr_crb_boards as b', 'b.id', '=', 'm.board_id')
            ->join('change_control_records as c', 'c.id', '=', 'b.change_control_record_id')
            ->where('m.user_id', $request->user()->id)->orderByDesc('m.id')
            ->get(['b.change_control_record_id','b.required_quorum','b.status','c.ccr_number','c.title']);
        return view('ccr.crb-queue', compact('items'));
    }

    public function configure(Request $request, int $id): RedirectResponse
    {
        abort_unless($request->user()->hasRole('super-admin'), 403);
        $input = Validator::make($request->all(), ['required_quorum' => ['required','integer','between:2,7']])->validate();
        DB::transaction(function () use ($request, $id, $input) {
            $ccr = DB::table('change_control_records')->where('id', $id)->lockForUpdate()->first();
            abort_if(!$ccr, 404);
            abort_unless($ccr->status === 'draft', 409);
            abort_unless(!DB::table('ccr_crb_boards')->where('change_control_record_id', $id)->exists(), 409, 'CRB board already configured.');
            $now = now('UTC');
            DB::table('ccr_crb_boards')->insert([
                'change_control_record_id'=>$id, 'required_quorum'=>$input['required_quorum'],
                'governance_policy'=>'provisional_crb_v1', 'status'=>'configuring',
                'configured_by_user_id'=>$request->user()->id, 'created_at'=>$now, 'updated_at'=>$now,
            ]);
            $this->audit($request, $id, 'ccr.crb.board_configured', ['required_quorum'=>$input['required_quorum'], 'policy'=>'provisional_crb_v1']);
        });
        return redirect()->route('ccr.crb.show', $id)->with('success', 'Provisional CRB governance recorded. No vote or approval granted.');
    }

    public function appoint(Request $request, int $id): RedirectResponse
    {
        abort_unless($request->user()->hasRole('super-admin'), 403);
        $input = Validator::make($request->all(), ['user_id' => ['required','integer','exists:users,id']])->validate();
        DB::transaction(function () use ($request, $id, $input) {
            $ccr = DB::table('change_control_records')->where('id', $id)->lockForUpdate()->first();
            abort_if(!$ccr, 404);
            abort_unless($ccr->status === 'draft', 409);
            $board = DB::table('ccr_crb_boards')->where('change_control_record_id', $id)->lockForUpdate()->first();
            abort_unless($board && $board->status === 'configuring', 409);
            $member = User::findOrFail($input['user_id']);
            abort_unless($member->is_active && $member->hasRole('crb-member'), 422, 'Select an active CRB member.');
            abort_unless((int)$member->id !== (int)$ccr->created_by, 409, 'CCR creator cannot sit on this board.');
            $qa = DB::table('ccr_qa_preapprovals')->where('change_control_record_id', $id)->first();
            abort_unless(!$qa || (int)$qa->reviewer_user_id !== (int)$member->id, 409, 'Independent QA reviewer cannot also sit on this CCR board.');
            abort_unless(!DB::table('ccr_crb_members')->where('board_id', $board->id)->where('user_id', $member->id)->exists(), 409, 'Already appointed.');
            $now = now('UTC');
            DB::table('ccr_crb_members')->insert([
                'board_id'=>$board->id, 'user_id'=>$member->id,
                'appointed_by_user_id'=>$request->user()->id, 'participation'=>'member',
                'created_at'=>$now, 'updated_at'=>$now,
            ]);
            $this->audit($request, $id, 'ccr.crb.member_appointed', ['user_id'=>$member->id, 'board_id'=>$board->id]);
        });
        return redirect()->route('ccr.crb.show', $id)->with('success', 'CRB member appointed. Voting is not available in CCR6C.1.');
    }
}
