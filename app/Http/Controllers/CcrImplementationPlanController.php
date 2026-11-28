<?php

namespace App\Http\Controllers;

use App\Services\Ccr\CcrCrbReadiness;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\View\View;

/** CCR6D.1: planning drafts only; no execution, release or completion authority. */
final class CcrImplementationPlanController
{
    private function action(int $actionId): object
    {
        $action = DB::table('ccr_actions as a')
            ->join('change_control_records as c', 'c.id', '=', 'a.change_control_record_id')
            ->where('a.id', $actionId)
            ->select('a.*', 'c.status as ccr_status', 'c.ccr_number', 'c.title as ccr_title', 'c.created_by as ccr_creator_id')
            ->first();
        abort_if(!$action, 404);
        return $action;
    }

    private function authorizeRead(Request $request, object $action): void
    {
        abort_unless((int)$action->owner_user_id === (int)$request->user()->id
            || $request->user()->hasRole('super-admin')
            || (int)$action->ccr_creator_id === (int)$request->user()->id, 403);
    }

    public function show(Request $request, int $actionId, CcrCrbReadiness $readiness): View
    {
        $action = $this->action($actionId);
        $this->authorizeRead($request, $action);
        $plan = DB::table('ccr_action_implementation_plans')->where('action_id', $actionId)->first();
        $evidence = DB::table('ccr_action_evidence_reviews')->where('action_id', $actionId)->first();
        $dependency = $action->depends_on_action_id ? DB::table('ccr_actions')
            ->where('id', $action->depends_on_action_id)->first(['id', 'title', 'status']) : null;
        $screenings = DB::table('ccr_regulatory_market_screenings as s')
            ->join('countries as co', 'co.id', '=', 's.country_id')
            ->where('s.change_control_record_id', $action->change_control_record_id)
            ->orderBy('co.name')->get(['co.name as market_name', 's.status']);
        $report = $readiness->inspect((int)$action->change_control_record_id);
        $canEdit = (int)$action->owner_user_id === (int)$request->user()->id
            && $action->ccr_status === 'draft' && $action->status === 'proposed'
            && !$this->decisionWindowLocked((int)$action->change_control_record_id);
        return view('ccr.implementation-plan', compact('action', 'plan', 'evidence', 'dependency', 'screenings', 'report', 'canEdit'));
    }

    private function decisionWindowLocked(int $ccrId): bool
    {
        // Never allow a plan mutation during/after a QA decision or any CRB ballot.
        $qa = DB::table('ccr_qa_preapprovals')->where('change_control_record_id', $ccrId)->first();
        if ($qa && in_array($qa->status, ['submitted', 'preapproved'], true)) return true;
        return DB::table('ccr_crb_ballots as b')
            ->join('ccr_crb_boards as board', 'board.id', '=', 'b.board_id')
            ->where('board.change_control_record_id', $ccrId)->exists();
    }

    public function save(Request $request, int $actionId): RedirectResponse
    {
        $action = $this->action($actionId);
        abort_unless((int)$action->owner_user_id === (int)$request->user()->id, 403);
        abort_unless($action->ccr_status === 'draft' && $action->status === 'proposed'
            && !$this->decisionWindowLocked((int)$action->change_control_record_id), 409, 'Planning is locked by QA/CRB decisions or CCR state.');
        $data = Validator::make($request->all(), [
            'implementation_steps' => ['required','string','min:20','max:10000'],
            'verification_criteria' => ['required','string','min:20','max:10000'],
            'rollback_plan' => ['required','string','min:20','max:10000'],
            'dependency_notes' => ['required','string','min:15','max:5000'],
            'market_restrictions' => ['required','string','min:15','max:5000'],
            'proposed_start_date' => ['nullable','date'],
            'target_end_date' => ['nullable','date','after_or_equal:proposed_start_date'],
        ])->validate();
        $new = [];
        foreach (['implementation_steps','verification_criteria','rollback_plan','dependency_notes','market_restrictions'] as $field) {
            $new[$field] = trim($data[$field]);
        }
        $new['proposed_start_date'] = $data['proposed_start_date'] ?? null;
        $new['target_end_date'] = $data['target_end_date'] ?? null;
        DB::transaction(function () use ($actionId, $request, $new) {
            $locked = DB::table('ccr_actions')->where('id', $actionId)->lockForUpdate()->first();
            abort_if(!$locked, 404);
            $ccr = DB::table('change_control_records')->where('id', $locked->change_control_record_id)->first();
            abort_unless($ccr && $ccr->status === 'draft' && $locked->status === 'proposed'
                && (int)$locked->owner_user_id === (int)$request->user()->id
                && !$this->decisionWindowLocked((int)$ccr->id), 409);
            $old = DB::table('ccr_action_implementation_plans')->where('action_id', $actionId)->first();
            if ($old) {
                $same = true;
                foreach ($new as $key => $value) {
                    if (($old->{$key} ?? null) !== $value) { $same = false; break; }
                }
                if ($same) return;
            }
            $now = now('UTC');
            if ($old) {
                DB::table('ccr_action_implementation_plans')->where('id', $old->id)->update($new + [
                    'revision' => (int)$old->revision + 1,
                    'updated_by_user_id' => $request->user()->id,
                    'updated_at' => $now,
                ]);
            } else {
                DB::table('ccr_action_implementation_plans')->insert($new + [
                    'action_id' => $actionId, 'status' => 'draft', 'revision' => 1,
                    'updated_by_user_id' => $request->user()->id,
                    'created_at' => $now, 'updated_at' => $now,
                ]);
            }
            DB::table('audit_logs')->insert([
                'actor_user_id' => $request->user()->id,
                'entity_type' => 'change_control_record', 'entity_id' => $ccr->id,
                'action' => 'ccr.implementation.plan.draft_saved',
                'old_values' => $old ? json_encode(['revision' => $old->revision], JSON_THROW_ON_ERROR) : null,
                'new_values' => json_encode(['action_id' => $actionId, 'revision' => $old ? $old->revision + 1 : 1,
                    'planning_only' => true], JSON_THROW_ON_ERROR),
                'created_at' => $now, 'updated_at' => $now,
            ]);
        });
        return redirect()->route('ccr.implementation-plan.show', $actionId)->with('success',
            'Implementation PLAN DRAFT saved. No action started, approved, completed or released.');
    }
}
