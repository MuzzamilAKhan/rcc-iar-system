<?php

namespace App\Services\Ccr;

use Illuminate\Support\Facades\DB;

/** CCR6F.1: read-only SOP evidence consistency report. NEVER grants company approval. */
final class CcrAuthorizationGovernanceReadiness
{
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

        $count = array_sum(array_map(static fn (array $section): int => count($section['issues']), $sections));
        return [
            'ccr' => $ccr,
            'policy' => $policy,
            'evidence' => $evidence,
            'sections' => $sections,
            'blocker_count' => $count,
            'metadata_consistent' => $count === 0,
            'authorization_status' => 'NOT_AUTHORIZED',
            'activation_allowed' => false,
            'execution_allowed' => false,
            'market_release_allowed' => false,
            'notice' => 'Evidence consistency is not proof of company SOP activation, authorized signatory validation, CCR approval, implementation permission, or market release. Formal controlled authorization remains unavailable.',
        ];
    }
}
