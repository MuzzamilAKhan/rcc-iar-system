<?php

namespace App\Services\Ccr;

use Illuminate\Support\Facades\DB;

/** CCR6F.3: read-only audit trace completeness added; NEVER company approval. */
final class CcrAuthorizationGovernanceReadiness
{
    /**
     * Advisory trace completeness only. Legacy/imported rows may predate audit logging.
     * Never upgrades readiness, authorizes an operation, or asserts tamper resistance.
     */
    private function auditTrace(int $ccrId, ?object $policy, ?object $evidence): array
    {
        $events = DB::table('audit_logs')
            ->where('entity_type', 'change_control_record')
            ->where('entity_id', $ccrId)
            ->whereIn('action', [
                'ccr.authorization_policy.draft_saved',
                'ccr.authorization_policy.submitted',
                'ccr.authorization_policy.reviewed',
                'ccr.policy_evidence.draft_saved',
                'ccr.policy_evidence.submitted',
                'ccr.policy_evidence.reviewed',
            ])->orderBy('id')->get();
        $checks = [];
        $requirements = [
            ['row' => $policy, 'label' => 'Policy draft', 'action' => 'ccr.authorization_policy.draft_saved', 'actor' => 'drafted_by_user_id'],
            ['row' => $policy, 'label' => 'Policy submission', 'action' => 'ccr.authorization_policy.submitted', 'actor' => 'submitted_by_user_id'],
            ['row' => $policy, 'label' => 'Policy technical review', 'action' => 'ccr.authorization_policy.reviewed', 'actor' => 'reviewed_by_user_id'],
            ['row' => $evidence, 'label' => 'Evidence draft', 'action' => 'ccr.policy_evidence.draft_saved', 'actor' => 'recorded_by_user_id'],
            ['row' => $evidence, 'label' => 'Evidence submission', 'action' => 'ccr.policy_evidence.submitted', 'actor' => 'submitted_by_user_id'],
            ['row' => $evidence, 'label' => 'Evidence verification', 'action' => 'ccr.policy_evidence.reviewed', 'actor' => 'verified_by_user_id'],
        ];
        foreach ($requirements as $req) {
            $row = $req['row'];
            if (!$row) continue;
            $action = $req['action'];
            $revision = (int) $row->revision;
            $actorId = $row->{$req['actor']};
            $matching = $events->filter(static function ($event) use ($action, $revision) {
                if ($event->action !== $action) return false;
                $payload = json_decode((string) $event->new_values, true);
                return is_array($payload) && isset($payload['revision']) &&
                    filter_var($payload['revision'], FILTER_VALIDATE_INT) !== false &&
                    (int) $payload['revision'] === $revision;
            });
            // A returned audit event also uses 'reviewed'; only the current decision can support trace.
            if ($action === 'ccr.authorization_policy.reviewed') {
                $matching = $matching->filter(static function ($event) {
                    $payload = json_decode((string) $event->new_values, true);
                    return ($payload['status'] ?? null) === 'reviewed';
                });
            }
            if ($action === 'ccr.policy_evidence.reviewed') {
                $matching = $matching->filter(static function ($event) {
                    $payload = json_decode((string) $event->new_values, true);
                    return ($payload['status'] ?? null) === 'verified';
                });
            }
            $match = $matching->last();
            $status = !$match ? 'MISSING' :
                (!$actorId || (int) $match->actor_user_id !== (int) $actorId ? 'ACTOR_MISMATCH' : 'PRESENT');
            $checks[] = ['label' => $req['label'], 'status' => $status, 'action' => $action];
        }
        return [
            'checks' => $checks,
            'missing_count' => count(array_filter($checks, static fn (array $c): bool => $c['status'] !== 'PRESENT')),
            'status' => $checks === [] ? 'NOT_APPLICABLE' :
                (count(array_filter($checks, static fn (array $c): bool => $c['status'] !== 'PRESENT')) === 0
                    ? 'EVENTS_LOCATED' : 'INCOMPLETE_TRACE'),
            'notice' => 'Audit event presence is only a metadata trace check; it is not proof of document authenticity, historical immutability, electronic signatures, or approval. Historical/imported records may have incomplete audit history.',
        ];
    }

    public function inspect(int $ccrId): array
    {
        $ccr = DB::table('change_control_records')->where('id', $ccrId)->first();
        abort_if(!$ccr, 404);

        $policy = DB::table('ccr_authorization_policy_drafts')
            ->where('change_control_record_id', $ccrId)->first();
        $evidence = DB::table('ccr_policy_approval_evidence')
            ->where('change_control_record_id', $ccrId)->first();

        $sections = [];
        $policyIssues = [];
        if (!$policy) {
            $policyIssues[] = 'No company-specific authorization policy draft has been recorded.';
        } else {
            if ($policy->status !== 'reviewed') {
                $policyIssues[] = 'Authorization policy draft has not completed independent technical review.';
            }
            if (!$policy->reviewed_revision || (int) $policy->reviewed_revision !== (int) $policy->revision) {
                $policyIssues[] = 'Technical review does not cover the current policy revision.';
            }
            if (!$policy->reviewed_by_user_id || !$policy->reviewed_at) {
                $policyIssues[] = 'Technical review actor or timestamp is missing.';
            }
            if (!$policy->submitted_revision || (int) $policy->submitted_revision !== (int) $policy->revision || !$policy->submitted_at || !$policy->submitted_by_user_id) {
                $policyIssues[] = 'Policy submission metadata does not cover the current revision.';
            }
            if (!$policy->reviewer_user_id || !$policy->reviewed_by_user_id ||
                (int) $policy->reviewer_user_id !== (int) $policy->reviewed_by_user_id) {
                $policyIssues[] = 'Technical reviewer does not match the assigned independent reviewer.';
            }
            if ($policy->reviewed_by_user_id && $policy->submitted_by_user_id &&
                (int) $policy->reviewed_by_user_id === (int) $policy->submitted_by_user_id) {
                $policyIssues[] = 'Policy submitter and technical reviewer are the same person.';
            }
            if ($policy->submitted_at && $policy->reviewed_at &&
                strtotime($policy->reviewed_at) < strtotime($policy->submitted_at)) {
                $policyIssues[] = 'Technical review timestamp predates policy submission.';
            }
            if ($policy->reviewed_by_user_id && (int) $policy->reviewed_by_user_id === (int) $policy->drafted_by_user_id) {
                $policyIssues[] = 'Policy drafter and technical reviewer are the same person.';
            }
        }
        $sections[] = ['title' => 'Technical policy review', 'issues' => $policyIssues];

        $evidenceIssues = [];
        if (!$evidence) {
            $evidenceIssues[] = 'No source SOP approval evidence metadata has been recorded.';
        } else {
            if ($evidence->status !== 'verified') {
                $evidenceIssues[] = 'Source SOP approval evidence has not completed independent verification.';
            }
            if (!$evidence->verified_revision || (int) $evidence->verified_revision !== (int) $evidence->revision) {
                $evidenceIssues[] = 'Evidence verification does not cover the current evidence revision.';
            }
            if (!$evidence->verified_by_user_id || !$evidence->verified_at) {
                $evidenceIssues[] = 'Evidence verification actor or timestamp is missing.';
            }
            if (!$evidence->submitted_revision || (int) $evidence->submitted_revision !== (int) $evidence->revision ||
                !$evidence->submitted_at || !$evidence->submitted_by_user_id) {
                $evidenceIssues[] = 'Evidence submission metadata does not cover the current revision.';
            }
            if ($evidence->submitted_at && $evidence->verified_at &&
                strtotime($evidence->verified_at) < strtotime($evidence->submitted_at)) {
                $evidenceIssues[] = 'Evidence verification timestamp predates evidence submission.';
            }
            if ($evidence->source_approval_date && strtotime($evidence->source_approval_date) > time()) {
                $evidenceIssues[] = 'Referenced source approval date is in the future.';
            }
            if ($policy && $policy->reviewed_at && $evidence->submitted_at &&
                strtotime($evidence->submitted_at) < strtotime($policy->reviewed_at)) {
                $evidenceIssues[] = 'Evidence was submitted before the current policy technical review.';
            }
            if ($evidence->verified_by_user_id && (int) $evidence->verified_by_user_id === (int) $evidence->recorded_by_user_id) {
                $evidenceIssues[] = 'Evidence recorder and verifier are the same person.';
            }
            if ($evidence->submitted_by_user_id && $evidence->verified_by_user_id &&
                (int) $evidence->submitted_by_user_id === (int) $evidence->verified_by_user_id) {
                $evidenceIssues[] = 'Evidence submitter and verifier are the same person.';
            }
            if ($policy) {
                if ((int) $evidence->policy_revision_snapshot !== (int) $policy->revision) {
                    $evidenceIssues[] = 'Evidence references an outdated policy draft revision.';
                }
                if ($evidence->approved_sop_reference !== $policy->sop_identifier ||
                    $evidence->approved_sop_revision !== $policy->sop_revision) {
                    $evidenceIssues[] = 'Evidence SOP identifier/revision does not match current technical policy draft.';
                }
            }
        }
        $sections[] = ['title' => 'Source approval evidence verification', 'issues' => $evidenceIssues];

        $trace = $this->auditTrace($ccrId, $policy, $evidence);
        $count = array_sum(array_map(static fn (array $section): int => count($section['issues']), $sections));
        return [
            'ccr' => $ccr,
            'policy' => $policy,
            'evidence' => $evidence,
            'sections' => $sections,
            'blocker_count' => $count,
            'metadata_consistent' => $count === 0,
            'audit_trace' => $trace,
            'revision_snapshot' => [
                'policy_current' => $policy?->revision,
                'policy_submitted' => $policy?->submitted_revision,
                'policy_reviewed' => $policy?->reviewed_revision,
                'evidence_current' => $evidence?->revision,
                'evidence_submitted' => $evidence?->submitted_revision,
                'evidence_verified' => $evidence?->verified_revision,
                'evidence_policy_reference' => $evidence?->policy_revision_snapshot,
            ],
            'snapshot_status' => $count === 0 ? 'CONSISTENT_METADATA' : 'REQUIRES_REVIEW',
            'authorization_status' => 'NOT_AUTHORIZED',
            'activation_allowed' => false,
            'execution_allowed' => false,
            'market_release_allowed' => false,
            'notice' => 'Evidence consistency is not proof of company SOP activation, authorized signatory validation, CCR approval, implementation permission, or market release. Formal controlled authorization remains unavailable.',
        ];
    }
}
