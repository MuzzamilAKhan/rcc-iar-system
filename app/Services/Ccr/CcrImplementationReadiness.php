<?php

namespace App\Services\Ccr;

use Illuminate\Support\Facades\DB;

/** CCR6D.2: read-only pre-implementation gap analysis. NEVER an authorization decision. */
final class CcrImplementationReadiness
{
    public function inspect(int $actionId): array
    {
        $action = DB::table('ccr_actions')->where('id', $actionId)->first();
        abort_if(!$action, 404);
        $ccrId = (int) $action->change_control_record_id;
        $ccr = DB::table('change_control_records')->where('id', $ccrId)->first();
        abort_if(!$ccr, 404);

        $crb = app(CcrCrbReadiness::class)->inspect($ccrId);
        $plan = DB::table('ccr_action_implementation_plans')->where('action_id', $actionId)->first();
        $evidence = DB::table('ccr_action_evidence_reviews')->where('action_id', $actionId)->first();
        $sections = [];

        $assessment = [];
        if ($crb['assessment']['blocker_count'] > 0) {
            $assessment[] = 'Preliminary assessment review has '.$crb['assessment']['blocker_count'].' open blocker(s).';
        }
        foreach ($crb['issues'] as $issue) {
            $assessment[] = $issue;
        }
        $sections[] = ['title' => 'Cross-functional assessment, QA and CRB prerequisites', 'issues' => array_values(array_unique($assessment))];

        $planning = [];
        if ($action->status !== 'proposed') {
            $planning[] = 'Action has an unexpected state: '.$action->status.'.';
        }
        if ($ccr->status !== 'draft') {
            $planning[] = 'CCR is not in the supported draft planning state.';
        }
        if (!$plan) {
            $planning[] = 'Assigned owner has not recorded an implementation planning draft.';
        } else {
            if ($plan->status !== 'draft') $planning[] = 'Implementation plan has an unexpected state.';
            foreach (['implementation_steps', 'verification_criteria', 'rollback_plan', 'dependency_notes', 'market_restrictions'] as $field) {
                if (trim((string) $plan->{$field}) === '') {
                    $planning[] = 'Missing plan field: '.str_replace('_', ' ', $field).'.';
                }
            }
            if ($plan->proposed_start_date && $plan->target_end_date &&
                $plan->target_end_date < $plan->proposed_start_date) {
                $planning[] = 'Proposed completion precedes proposed start date.';
            }
            if ($plan->target_end_date && $plan->target_end_date > $action->due_date) {
                $planning[] = 'Proposed completion exceeds current action due date; controlled rescheduling requires review.';
            }
        }
        if (!$evidence || $evidence->status !== 'reviewed') {
            $planning[] = 'Preparation evidence has not received independent review.';
        }
        if ($action->depends_on_action_id) {
            $dependency = DB::table('ccr_actions')->where('id', $action->depends_on_action_id)->first();
            if (!$dependency || (int) $dependency->change_control_record_id !== $ccrId) {
                $planning[] = 'Action dependency is missing or belongs to another CCR.';
            } else {
                $planning[] = 'Dependent action #'.$dependency->id.' has no verified authorized completion workflow.';
            }
        }
        $sections[] = ['title' => 'Action plan, reviewed preparation and dependencies', 'issues' => $planning];

        $markets = DB::table('ccr_regulatory_market_screenings as s')
            ->join('countries as c', 'c.id', '=', 's.country_id')
            ->where('s.change_control_record_id', $ccrId)
            ->orderBy('c.name')
            ->get(['s.id', 's.status', 'c.name as name']);
        $marketIssues = [];
        if ($markets->isEmpty()) {
            $marketIssues[] = 'Mandatory affected-market screening coverage has not been established.';
        }
        foreach ($markets as $market) {
            // Reviewed preliminary RA assessment is NOT evidence of authority filings or market authorization.
            $marketIssues[] = $market->name.': no verified market-specific implementation/release authorization is recorded.';
        }
        $sections[] = ['title' => 'Country-specific regulatory and market release holds', 'issues' => $marketIssues];

        $documentIssues = [];
        $docs = DB::table('ccr_document_impacts')->where('change_control_record_id', $ccrId)->get();
        foreach ($docs as $doc) {
            $documentIssues[] = $doc->document_identifier.': no independently approved controlled-document revision/release has been verified.';
        }
        $sections[] = ['title' => 'Controlled documentation', 'issues' => $documentIssues];

        $ballot = DB::table('ccr_crb_ballots as b')
            ->join('ccr_crb_boards as board', 'board.id', '=', 'b.board_id')
            ->where('board.change_control_record_id', $ccrId)
            ->select('b.status', 'b.recommendation')->first();
        $authorization = [
            'Company-approved SOP authorization policy and designated signatories are not configured.',
            'No formal independent QA/CRB implementation authorization has been issued.',
            'A provisional CRB recommendation is not a binding approval or implementation release.',
            'No controlled implementation execution, verification or closure workflow is enabled.',
        ];
        if (!$ballot || $ballot->status !== 'closed' || $ballot->recommendation !== 'recommended') {
            $authorization[] = 'No completed favorable provisional CRB recommendation is on record.';
        }
        $sections[] = ['title' => 'Formal authorization and execution controls (always blocked)', 'issues' => $authorization];

        $total = array_sum(array_map(static fn (array $section): int => count($section['issues']), $sections));
        return [
            'action' => $action,
            'ccr' => $ccr,
            'plan' => $plan,
            'evidence' => $evidence,
            'market_count' => $markets->count(),
            'assessment_blockers' => $crb['assessment']['blocker_count'],
            'sections' => $sections,
            'blocker_count' => $total,
            'authorization_status' => 'NOT_AUTHORIZED',
            'execution_allowed' => false,
            'notice' => 'This report is a preliminary read-only gap analysis, NOT a regulatory decision, QA/CRB approval, permission to execute, or market release.',
        ];
    }
}
