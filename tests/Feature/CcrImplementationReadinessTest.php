<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Ccr\CcrImplementationReadiness;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class CcrImplementationReadinessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    private function fixture(): array
    {
        $creator = User::factory()->create(['is_active' => true]); $creator->assignRole('global-ra');
        $owner = User::factory()->create(['is_active' => true]); $owner->assignRole('local-ra');
        $outsider = User::factory()->create(['is_active' => true]); $outsider->assignRole('local-ra');
        $admin = User::factory()->create(['is_active' => true]); $admin->assignRole('super-admin');
        $now = now('UTC');
        $ccrId = DB::table('change_control_records')->insertGetId([
            'ccr_number' => 'CCR-READINESS-'.uniqid(), 'created_by' => $creator->id,
            'title' => 'Synthetic readiness check', 'change_type' => 'materials',
            'current_state' => 'A', 'proposed_state' => 'B', 'reason_for_change' => 'Synthetic test',
            'change_duration' => 'permanent', 'status' => 'draft',
            'created_at' => $now, 'updated_at' => $now,
        ]);
        $actionId = DB::table('ccr_actions')->insertGetId([
            'change_control_record_id' => $ccrId, 'title' => 'Synthetic supplier verification',
            'description' => 'Prepare synthetic evidence and an implementation plan.',
            'owner_user_id' => $owner->id, 'created_by_user_id' => $creator->id,
            'due_date' => now()->addDays(30)->toDateString(), 'status' => 'proposed',
            'created_at' => $now, 'updated_at' => $now,
        ]);
        return [$creator, $owner, $outsider, $admin, $ccrId, $actionId];
    }

    public function test_missing_prerequisites_are_blocked_and_read_only(): void
    {
        Mail::fake();
        [, $owner,,, $ccrId, $actionId] = $this->fixture();
        $before = DB::table('audit_logs')->count();
        $response = $this->actingAs($owner)->get(route('ccr.implementation-readiness.show', $actionId));
        $response->assertOk()->assertSee('IMPLEMENTATION NOT AUTHORIZED')
            ->assertSee('Assigned owner has not recorded an implementation planning draft.')
            ->assertSee('No formal independent QA/CRB implementation authorization');
        $this->assertSame($before, DB::table('audit_logs')->count());
        $this->assertDatabaseHas('ccr_actions', ['id' => $actionId, 'status' => 'proposed']);
        $this->assertDatabaseHas('change_control_records', ['id' => $ccrId, 'status' => 'draft']);
        Mail::assertNothingOutgoing();
    }

    public function test_saved_plan_is_still_not_permission_to_execute(): void
    {
        [, $owner,,, $ccrId, $actionId] = $this->fixture();
        $now = now('UTC');
        DB::table('ccr_action_implementation_plans')->insert([
            'action_id' => $actionId,
            'implementation_steps' => 'Synthetic proposed implementation activities only.',
            'verification_criteria' => 'Synthetic verification criteria only.',
            'rollback_plan' => 'Maintain currently authorized material.',
            'dependency_notes' => 'Await formal approvals and evidence.',
            'market_restrictions' => 'Hold all markets until RA clearance.',
            'status' => 'draft', 'revision' => 1,
            'updated_by_user_id' => $owner->id,
            'created_at' => $now, 'updated_at' => $now,
        ]);
        $report = app(CcrImplementationReadiness::class)->inspect($actionId);
        $this->assertFalse($report['execution_allowed']);
        $this->assertSame('NOT_AUTHORIZED', $report['authorization_status']);
        $this->assertGreaterThan(0, $report['blocker_count']);
        $this->assertSame('draft', DB::table('change_control_records')->where('id', $ccrId)->value('status'));
        $this->actingAs($owner)->get(route('ccr.implementation-readiness.show', $actionId))
            ->assertOk()->assertSee('Plan: DRAFT');
    }

    public function test_unauthorized_user_cannot_access_other_action_report(): void
    {
        [$creator, $owner, $outsider, $admin,, $actionId] = $this->fixture();
        $this->actingAs($outsider)->get(route('ccr.implementation-readiness.show', $actionId))->assertForbidden();
        $this->actingAs($owner)->get(route('ccr.implementation-readiness.show', $actionId))->assertOk();
        $this->actingAs($creator)->get(route('ccr.implementation-readiness.show', $actionId))->assertOk();
        $this->actingAs($admin)->get(route('ccr.implementation-readiness.show', $actionId))->assertOk();
    }

    public function test_dependency_and_due_date_inconsistency_are_visible(): void
    {
        [, $owner,,, $ccrId, $actionId] = $this->fixture();
        $now = now('UTC');
        $dependencyId = DB::table('ccr_actions')->insertGetId([
            'change_control_record_id' => $ccrId, 'title' => 'Synthetic prerequisite',
            'description' => 'Unexecuted dependency', 'owner_user_id' => $owner->id,
            'created_by_user_id' => $owner->id, 'due_date' => now()->addDays(15)->toDateString(),
            'status' => 'proposed', 'created_at' => $now, 'updated_at' => $now,
        ]);
        DB::table('ccr_actions')->where('id', $actionId)->update(['depends_on_action_id' => $dependencyId]);
        DB::table('ccr_action_implementation_plans')->insert([
            'action_id' => $actionId, 'implementation_steps' => str_repeat('Step ', 6),
            'verification_criteria' => str_repeat('Check ', 6), 'rollback_plan' => str_repeat('Hold ', 6),
            'dependency_notes' => str_repeat('Prerequisite ', 3), 'market_restrictions' => str_repeat('Hold ', 6),
            'proposed_start_date' => now()->addDays(20)->toDateString(),
            'target_end_date' => now()->addDays(40)->toDateString(),
            'status' => 'draft', 'revision' => 1, 'updated_by_user_id' => $owner->id,
            'created_at' => $now, 'updated_at' => $now,
        ]);
        $report = app(CcrImplementationReadiness::class)->inspect($actionId);
        $issues = implode(' ', array_merge(...array_map(static fn ($s) => $s['issues'], $report['sections'])));
        $this->assertStringContainsString('exceeds current action due date', $issues);
        $this->assertStringContainsString('no verified authorized completion workflow', $issues);
        $this->assertFalse($report['execution_allowed']);
    }
}
