<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Ccr\CcrAuthorizationGovernanceReadiness;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CcrAuthorizationGovernanceReadinessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    private function fixture(): array
    {
        $owner = User::factory()->create(['is_active' => true]);
        $owner->assignRole('global-ra');
        $admin = User::factory()->create(['is_active' => true]);
        $admin->assignRole('super-admin');
        $other = User::factory()->create(['is_active' => true]);
        $other->assignRole('local-ra');
        $now = now('UTC');
        $id = DB::table('change_control_records')->insertGetId([
            'ccr_number' => 'CCR-GOV-'.uniqid(), 'created_by' => $owner->id,
            'title' => 'Synthetic governance test', 'change_type' => 'materials',
            'current_state' => 'A', 'proposed_state' => 'B', 'reason_for_change' => 'Test',
            'change_duration' => 'permanent', 'status' => 'draft',
            'created_at' => $now, 'updated_at' => $now,
        ]);
        return [$owner, $admin, $other, $id];
    }

    public function test_missing_audit_trace_is_advisory_and_does_not_write(): void
    {
        [$owner, , , $id] = $this->fixture();
        $before = DB::table('audit_logs')->count();
        $report = app(CcrAuthorizationGovernanceReadiness::class)->inspect($id);
        $this->assertSame('NOT_APPLICABLE', $report['audit_trace']['status']);
        $this->assertSame([], $report['audit_trace']['checks']);
        $this->actingAs($owner)->get(route('ccr.authorization-governance.readiness', $id))
            ->assertOk()->assertSee('Audit-event trace completeness');
        $this->assertSame($before, DB::table('audit_logs')->count());
        $this->assertFalse($report['activation_allowed']);
    }

    public function test_policy_audit_trace_detects_missing_and_actor_mismatch(): void
    {
        [$owner, $admin, , $id] = $this->fixture();
        $reviewer = User::factory()->create(['is_active' => true]);
        $reviewer->assignRole('qa-reviewer');
        $now = now('UTC');
        DB::table('ccr_authorization_policy_drafts')->insert([
            'change_control_record_id' => $id, 'status' => 'reviewed', 'revision' => 1,
            'sop_identifier' => 'SOP-TRACE', 'sop_revision' => 'A',
            'approval_authorities' => 'Independent company signatories.',
            'independence_rules' => 'Independent review required.',
            'required_evidence' => 'Controlled approval record.',
            'market_release_rules' => 'Independent market authorization.',
            'reassessment_triggers' => 'Material changes trigger review.',
            'drafted_by_user_id' => $admin->id,
            'submitted_by_user_id' => $admin->id,
            'reviewer_user_id' => $reviewer->id,
            'reviewed_by_user_id' => $reviewer->id,
            'submitted_revision' => 1, 'reviewed_revision' => 1,
            'submitted_at' => $now, 'reviewed_at' => $now,
            'created_at' => $now, 'updated_at' => $now,
        ]);
        $action = 'ccr.authorization_policy.draft_saved';
        DB::table('audit_logs')->insert([
            'actor_user_id' => $owner->id, 'entity_type' => 'change_control_record',
            'entity_id' => $id, 'action' => $action, 'old_values' => '{}',
            'new_values' => json_encode(['revision' => 1]),
            'created_at' => $now, 'updated_at' => $now,
        ]);
        $before = DB::table('audit_logs')->count();
        $report = app(CcrAuthorizationGovernanceReadiness::class)->inspect($id);
        $this->assertSame('INCOMPLETE_TRACE', $report['audit_trace']['status']);
        $this->assertSame(3, $report['audit_trace']['missing_count']);
        $this->assertSame('ACTOR_MISMATCH', $report['audit_trace']['checks'][0]['status']);
        $this->assertSame('MISSING', $report['audit_trace']['checks'][1]['status']);
        $this->assertSame($before, DB::table('audit_logs')->count());
        $this->assertSame('NOT_AUTHORIZED', $report['authorization_status']);
    }

    public function test_missing_policy_and_evidence_are_blocked_without_writes(): void
    {
        [$owner, , , $id] = $this->fixture();
        $before = DB::table('audit_logs')->count();
        $this->actingAs($owner)->get(route('ccr.authorization-governance.readiness', $id))
            ->assertOk()->assertSee('NOT AUTHORIZED');
        $report = app(CcrAuthorizationGovernanceReadiness::class)->inspect($id);
        $this->assertGreaterThan(0, $report['blocker_count']);
        $this->assertFalse($report['activation_allowed']);
        $this->assertFalse($report['execution_allowed']);
        $this->assertFalse($report['market_release_allowed']);
        $this->assertSame($before, DB::table('audit_logs')->count());
    }

    public function test_unrelated_user_cannot_view_governance_report(): void
    {
        [$owner, $admin, $other, $id] = $this->fixture();
        $url = route('ccr.authorization-governance.readiness', $id);
        $this->actingAs($other)->get($url)->assertForbidden();
        $this->actingAs($admin)->get($url)->assertOk();
        $this->actingAs($owner)->get($url)->assertOk();
    }

    public function test_revision_chain_inconsistency_is_detected_without_writes(): void
    {
        [$owner, $admin, , $id] = $this->fixture();
        $reviewer = User::factory()->create(['is_active' => true]);
        $reviewer->assignRole('qa-reviewer');
        $now = now('UTC');
        DB::table('ccr_authorization_policy_drafts')->insert([
            'change_control_record_id' => $id, 'status' => 'reviewed', 'revision' => 3,
            'sop_identifier' => 'SOP-TEST', 'sop_revision' => 'Rev A',
            'approval_authorities' => 'Controlled QA approval authorities.',
            'independence_rules' => 'Independent reviewer and submitter.',
            'required_evidence' => 'Controlled register and signatory record.',
            'market_release_rules' => 'Separate market release assessment.',
            'reassessment_triggers' => 'Changes trigger renewed review.',
            'drafted_by_user_id' => $admin->id, 'reviewer_user_id' => $reviewer->id,
            'submitted_by_user_id' => $admin->id, 'submitted_revision' => 2,
            'submitted_at' => $now, 'reviewed_by_user_id' => $admin->id,
            'reviewed_revision' => 3, 'reviewed_at' => $now,
            'created_at' => $now, 'updated_at' => $now,
        ]);
        DB::table('ccr_policy_approval_evidence')->insert([
            'change_control_record_id' => $id, 'status' => 'verified', 'revision' => 2,
            'policy_revision_snapshot' => 2, 'approved_sop_reference' => 'SOP-TEST',
            'approved_sop_revision' => 'Rev A', 'approval_record_reference' => 'TEST-002',
            'approval_authority' => 'Quality Authority', 'source_approval_date' => '2026-01-10',
            'evidence_scope_and_limitations' => 'Synthetic record for revision-chain test.',
            'recorded_by_user_id' => $admin->id, 'submitted_by_user_id' => $admin->id,
            'submitted_revision' => 1, 'submitted_at' => $now,
            'verified_by_user_id' => $reviewer->id, 'verified_revision' => 2,
            'verified_at' => $now, 'created_at' => $now, 'updated_at' => $now,
        ]);
        $auditBefore = DB::table('audit_logs')->count();
        $report = app(CcrAuthorizationGovernanceReadiness::class)->inspect($id);
        $issues = implode(' ', array_merge(...array_column($report['sections'], 'issues')));
        $this->assertStringContainsString('Policy submission metadata', $issues);
        $this->assertStringContainsString('Technical reviewer does not match', $issues);
        $this->assertStringContainsString('Evidence submission metadata', $issues);
        $this->assertStringContainsString('outdated policy draft revision', $issues);
        $this->assertSame('REQUIRES_REVIEW', $report['snapshot_status']);
        $this->assertFalse($report['execution_allowed']);
        $this->assertSame($auditBefore, DB::table('audit_logs')->count());
    }

    public function test_verified_consistent_metadata_never_authorizes(): void
    {
        [$owner, $admin, , $id] = $this->fixture();
        $reviewer = User::factory()->create(['is_active' => true]);
        $reviewer->assignRole('qa-reviewer');
        $now = now('UTC');
        DB::table('ccr_authorization_policy_drafts')->insert([
            'change_control_record_id' => $id, 'status' => 'reviewed', 'revision' => 2,
            'sop_identifier' => 'SOP-TEST', 'sop_revision' => 'Rev A',
            'approval_authorities' => 'Quality signatories by delegated authority.',
            'independence_rules' => 'Independent review is required.',
            'required_evidence' => 'Approved source register and signatory record.',
            'market_release_rules' => 'Every market requires separate release.',
            'reassessment_triggers' => 'Material changes trigger reassessment.',
            'drafted_by_user_id' => $admin->id, 'reviewer_user_id' => $reviewer->id,
            'reviewed_by_user_id' => $reviewer->id, 'reviewed_at' => $now,
            'reviewed_revision' => 2, 'submitted_by_user_id' => $admin->id,
            'submitted_revision' => 2, 'submitted_at' => $now,
            'created_at' => $now, 'updated_at' => $now,
        ]);
        DB::table('ccr_policy_approval_evidence')->insert([
            'change_control_record_id' => $id, 'status' => 'verified', 'revision' => 1,
            'policy_revision_snapshot' => 2, 'approved_sop_reference' => 'SOP-TEST',
            'approved_sop_revision' => 'Rev A', 'approval_record_reference' => 'TEST-001',
            'approval_authority' => 'Quality Authority', 'source_approval_date' => '2026-01-10',
            'evidence_scope_and_limitations' => 'Synthetic test record; not company authorization.',
            'recorded_by_user_id' => $admin->id, 'submitted_by_user_id' => $admin->id,
            'verified_by_user_id' => $reviewer->id, 'verified_at' => $now,
            'verified_revision' => 1, 'submitted_revision' => 1, 'submitted_at' => $now,
            'created_at' => $now, 'updated_at' => $now,
        ]);
        $report = app(CcrAuthorizationGovernanceReadiness::class)->inspect($id);
        $this->assertTrue($report['metadata_consistent']);
        $this->assertSame(0, $report['blocker_count']);
        $this->assertSame('CONSISTENT_METADATA', $report['snapshot_status']);
        $this->assertSame(2, (int) $report['revision_snapshot']['policy_submitted']);
        $this->assertSame(1, (int) $report['revision_snapshot']['evidence_verified']);
        $this->assertSame('NOT_AUTHORIZED', $report['authorization_status']);
        $this->assertFalse($report['execution_allowed']);
        DB::table('ccr_authorization_policy_drafts')->where('change_control_record_id', $id)
            ->update(['revision' => 3]);
        $stale = app(CcrAuthorizationGovernanceReadiness::class)->inspect($id);
        $this->assertFalse($stale['metadata_consistent']);
        $this->assertSame('REQUIRES_REVIEW', $stale['snapshot_status']);
        $this->assertGreaterThan(0, $stale['blocker_count']);
    }
}
