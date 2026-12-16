<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CcrSmeQuestionnaireSnapshotManifestTest extends TestCase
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
            'ccr_number' => 'CCR-8C-'.uniqid(), 'created_by' => $owner->id,
            'title' => 'Synthetic assembly change', 'change_type' => 'materials',
            'current_state' => 'Previous process', 'proposed_state' => 'Revised process',
            'reason_for_change' => 'Synthetic UAT', 'change_duration' => 'permanent',
            'status' => 'draft', 'created_at' => $now, 'updated_at' => $now,
        ]);
        DB::table('ccr_impact_decisions')->insert([
            'change_control_record_id' => $ccr, 'area_code' => 'manufacturing', 'decision' => 'selected',
            'suggested_by_rule' => true, 'decided_by' => $owner->id,
            'created_at' => $now, 'updated_at' => $now,
        ]);
        $assignment = DB::table('ccr_sme_assignments')->insertGetId([
            'change_control_record_id' => $ccr, 'area_code' => 'manufacturing',
            'assigned_to_user_id' => $assessor->id, 'assigned_by_user_id' => $owner->id,
            'status' => 'assigned', 'assigned_at' => $now, 'created_at' => $now, 'updated_at' => $now,
        ]);
        return [$owner, $assessor, $other, $assignment];
    }

    private function addVersion(string $catalog, int $version, string $status): int
    {
        $now = now('UTC');
        return DB::table('ccr_questionnaire_versions')->insertGetId([
            'catalog_code' => $catalog, 'version' => $version,
            'area_code' => 'manufacturing', 'title' => 'HIDDEN PRIVATE CATALOG TITLE',
            'status' => $status, 'source_reference' => 'HIDDEN-SOURCE', 'source_revision' => 'B',
            'created_at' => $now, 'updated_at' => $now,
        ]);
    }

    public function test_missing_candidate_renders_blocked_manifest_without_writes(): void
    {
        [, $sme, , $assignment] = $this->fixture();
        $this->actingAs($sme)->get(route('ccr.sme-questionnaire.readiness', $assignment))
            ->assertOk()->assertSee('NON_PERSISTED_METADATA_MANIFEST')
            ->assertSee('NO_CANDIDATE_VERSION')->assertSee('PREVIEW_ONLY_BLOCKED');
        $this->assertDatabaseCount('audit_logs', 0);
        $this->assertDatabaseCount('ccr_sme_responses', 0);
    }

    public function test_latest_revision_and_ambiguous_catalog_families_block_binding_without_leaks(): void
    {
        [, $sme, , $assignment] = $this->fixture();
        $v1 = $this->addVersion('SYNTH-8C', 1, 'reviewed');
        $v2 = $this->addVersion('SYNTH-8C', 2, 'draft');
        $this->addVersion('SECOND-FAMILY', 1, 'draft');
        DB::table('ccr_questionnaire_questions')->insert([
            'questionnaire_version_id' => $v2, 'question_key' => 'Q001', 'sort_order' => 1,
            'question_text' => 'HIDDEN SECRET QUESTION', 'response_type' => 'yes_no_uncertain',
            'is_required' => true, 'created_at' => now('UTC'), 'updated_at' => now('UTC'),
        ]);
        $result = $this->actingAs($sme)->get(route('ccr.sme-questionnaire.readiness', $assignment));
        $result->assertOk()->assertSee('Latest area version: v2')
            ->assertSee('MULTIPLE_CATALOG_FAMILIES_REQUIRE_AUTHORIZED_SELECTION')
            ->assertSee('LATEST_CANDIDATE_NOT_TECHNICALLY_REVIEWED')
            ->assertSee('FORMAL_QUESTIONNAIRE_RELEASE_NOT_CONFIGURED')
            ->assertDontSee('HIDDEN SECRET QUESTION')
            ->assertDontSee('HIDDEN-SOURCE')->assertDontSee('HIDDEN PRIVATE CATALOG TITLE');
        $this->assertDatabaseCount('ccr_sme_responses', 0);
        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_only_assignee_can_open_manifest(): void
    {
        [$owner, $sme, $other, $assignment] = $this->fixture();
        $this->actingAs($other)->get(route('ccr.sme-questionnaire.readiness', $assignment))->assertForbidden();
        $this->actingAs($owner)->get(route('ccr.sme-questionnaire.readiness', $assignment))->assertForbidden();
        $this->actingAs($sme)->get(route('ccr.sme-questionnaire.readiness', $assignment))->assertOk();
    }
}
