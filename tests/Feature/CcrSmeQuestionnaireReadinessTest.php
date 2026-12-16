<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CcrSmeQuestionnaireReadinessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    private function fixture(): array
    {
        $owner = User::factory()->create(['is_active' => true]); $owner->assignRole('global-ra');
        $assessor = User::factory()->create(['is_active' => true]); $assessor->assignRole('local-ra');
        $other = User::factory()->create(['is_active' => true]); $other->assignRole('local-ra');
        $now = now('UTC');
        $ccr = DB::table('change_control_records')->insertGetId([
            'ccr_number' => 'CCR-8B-'.uniqid(), 'created_by' => $owner->id,
            'title' => 'Synthetic supplier change', 'change_type' => 'materials',
            'current_state' => 'Old material', 'proposed_state' => 'New material',
            'reason_for_change' => 'Synthetic test', 'change_duration' => 'permanent',
            'status' => 'draft', 'created_at' => $now, 'updated_at' => $now,
        ]);
        DB::table('ccr_impact_decisions')->insert([
            'change_control_record_id' => $ccr, 'area_code' => 'materials', 'decision' => 'selected',
            'suggested_by_rule' => true, 'decided_by' => $owner->id,
            'created_at' => $now, 'updated_at' => $now,
        ]);
        $assignment = DB::table('ccr_sme_assignments')->insertGetId([
            'change_control_record_id' => $ccr, 'area_code' => 'materials',
            'assigned_to_user_id' => $assessor->id, 'assigned_by_user_id' => $owner->id,
            'status' => 'assigned', 'assigned_at' => $now, 'created_at' => $now, 'updated_at' => $now,
        ]);
        return [$owner, $assessor, $other, $ccr, $assignment];
    }

    public function test_assignee_sees_read_only_missing_catalog_blockers(): void
    {
        [, $assessor, , , $assignment] = $this->fixture();
        $this->actingAs($assessor)->get(route('ccr.sme-questionnaire.readiness', $assignment))
            ->assertOk()->assertSee('NO_CATALOG_VERSION_FOR_ASSIGNED_AREA')
            ->assertSee('FORMAL_QUESTIONNAIRE_RELEASE_NOT_CONFIGURED')
            ->assertSee('ASSIGNMENT_VERSION_BINDING_NOT_CONFIGURED')
            ->assertSee('NOT_ELIGIBLE')->assertSee('LIVE_READ_ONLY_PREVIEW');
        $this->assertDatabaseCount('ccr_sme_responses', 0);
        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_reviewed_catalog_and_matching_metadata_still_never_grant_release(): void
    {
        [$owner, $assessor, , , $assignment] = $this->fixture();
        $reviewer = User::factory()->create(['is_active' => true]); $reviewer->assignRole('qa-reviewer');
        $now = now('UTC');
        $version = DB::table('ccr_questionnaire_versions')->insertGetId([
            'catalog_code' => 'TEST-8B', 'version' => 1, 'area_code' => 'materials',
            'title' => 'PRIVATE-DO-NOT-DISPLAY', 'status' => 'reviewed',
            'source_reference' => 'PRIVATE-SOURCE-REF', 'source_revision' => 'B',
            'created_by_user_id' => $owner->id, 'submitted_by_user_id' => $owner->id,
            'reviewer_user_id' => $reviewer->id, 'reviewed_by_user_id' => $reviewer->id,
            'submitted_at' => $now, 'reviewed_at' => $now,
            'review_comment' => 'Synthetic review only, not approved.',
            'created_at' => $now, 'updated_at' => $now,
        ]);
        DB::table('ccr_questionnaire_questions')->insert([
            'questionnaire_version_id' => $version, 'question_key' => 'Q001', 'sort_order' => 1,
            'question_text' => 'PRIVATE QUESTION BODY DO NOT DISPLAY', 'response_type' => 'yes_no_uncertain',
            'is_required' => true, 'created_at' => $now, 'updated_at' => $now,
        ]);
        foreach (['ccr.questionnaire.draft_created', 'ccr.questionnaire.submitted', 'ccr.questionnaire.technical_review'] as $action) {
            DB::table('audit_logs')->insert(['actor_user_id' => $owner->id,
                'entity_type' => 'ccr_questionnaire_version', 'entity_id' => $version,
                'action' => $action, 'new_values' => '{"status":"reviewed"}',
                'created_at' => $now, 'updated_at' => $now]);
        }
        DB::table('ccr_questionnaire_source_evidence')->insert([
            'questionnaire_version_id' => $version,
            'document_identifier' => 'PRIVATE-SOURCE-REF', 'document_revision' => 'B',
            'evidence_reference' => 'PRIVATE-EV', 'custodian' => 'PRIVATE CUSTODIAN',
            'reference_location' => 'PRIVATE-PATH', 'source_checked_on' => now()->toDateString(),
            'recorded_by_user_id' => $owner->id, 'submitted_by_user_id' => $owner->id,
            'reviewer_user_id' => $reviewer->id, 'reviewed_by_user_id' => $reviewer->id,
            'submitted_at' => $now, 'reviewed_at' => $now,
            'status' => 'verified', 'created_at' => $now, 'updated_at' => $now,
        ]);
        $response = $this->actingAs($assessor)->get(route('ccr.sme-questionnaire.readiness', $assignment));
        $response->assertOk()->assertSee('MATCHING_METADATA_REVIEW_RECORDED')
            ->assertSee('EVENTS_PRESENT')->assertSee('NOT_ELIGIBLE')
            ->assertDontSee('PRIVATE-DO-NOT-DISPLAY')->assertDontSee('PRIVATE QUESTION BODY')
            ->assertDontSee('PRIVATE-SOURCE-REF')->assertDontSee('PRIVATE-PATH')->assertDontSee('PRIVATE CUSTODIAN');
    }

    public function test_unassigned_user_and_creator_cannot_see_assignment_report(): void
    {
        [$owner, $assessor, $other, , $assignment] = $this->fixture();
        $this->actingAs($other)->get(route('ccr.sme-questionnaire.readiness', $assignment))->assertForbidden();
        $this->actingAs($owner)->get(route('ccr.sme-questionnaire.readiness', $assignment))->assertForbidden();
        $this->actingAs($assessor)->get(route('ccr.sme-questionnaire.readiness', $assignment))->assertOk();
    }
}
