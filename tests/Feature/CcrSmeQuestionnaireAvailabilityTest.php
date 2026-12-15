<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CcrSmeQuestionnaireAvailabilityTest extends TestCase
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
        $sme = User::factory()->create(['is_active' => true]);
        $sme->assignRole('local-ra');
        $other = User::factory()->create(['is_active' => true]);
        $other->assignRole('local-ra');
        $now = now('UTC');
        $ccr = DB::table('change_control_records')->insertGetId([
            'ccr_number' => 'CCR-8A-'.uniqid(), 'created_by' => $owner->id,
            'title' => 'Synthetic controlled questionnaire integration', 'change_type' => 'materials',
            'current_state' => 'Synthetic old material', 'proposed_state' => 'Synthetic new material',
            'reason_for_change' => 'Local UAT', 'change_duration' => 'permanent',
            'status' => 'draft', 'created_at' => $now, 'updated_at' => $now,
        ]);
        DB::table('ccr_impact_decisions')->insert([
            'change_control_record_id' => $ccr, 'area_code' => 'materials', 'decision' => 'selected',
            'suggested_by_rule' => true, 'decided_by' => $owner->id,
            'created_at' => $now, 'updated_at' => $now,
        ]);
        $assignment = DB::table('ccr_sme_assignments')->insertGetId([
            'change_control_record_id' => $ccr, 'area_code' => 'materials',
            'assigned_to_user_id' => $sme->id, 'assigned_by_user_id' => $owner->id,
            'status' => 'assigned', 'assigned_at' => $now, 'created_at' => $now, 'updated_at' => $now,
        ]);
        return [$owner, $sme, $other, $assignment];
    }

    private function catalogVersion(string $area, string $code, string $status, string $privateText): void
    {
        $now = now('UTC');
        $id = DB::table('ccr_questionnaire_versions')->insertGetId([
            'catalog_code' => $code, 'version' => 1, 'area_code' => $area,
            'title' => 'PRIVATE-CATALOG-TITLE', 'status' => $status,
            'source_reference' => 'PRIVATE-SOURCE-ID', 'source_revision' => 'B',
            'created_at' => $now, 'updated_at' => $now,
        ]);
        DB::table('ccr_questionnaire_questions')->insert([
            'questionnaire_version_id' => $id, 'question_key' => 'Q001', 'sort_order' => 1,
            'question_text' => $privateText, 'response_type' => 'yes_no_uncertain',
            'is_required' => true, 'created_at' => $now, 'updated_at' => $now,
        ]);
    }

    public function test_assigned_sme_sees_area_scoped_unreleased_metadata_without_private_text_or_writes(): void
    {
        [, $sme, , $assignment] = $this->fixture();
        $this->catalogVersion('materials', 'TEST-MAT-CCR8A', 'reviewed', 'PRIVATE-MATERIALS-QUESTION-DO-NOT-LEAK');
        $this->catalogVersion('design', 'TEST-DESIGN-CCR8A', 'draft', 'PRIVATE-DESIGN-QUESTION-DO-NOT-LEAK');
        $before = DB::table('audit_logs')->count();
        $this->actingAs($sme)->get(route('ccr.sme-drafts.edit', $assignment))
            ->assertOk()
            ->assertSee('Controlled questionnaire availability')
            ->assertSee('UNRELEASED_VERSIONS_ONLY')
            ->assertSee('NOT_RELEASED')
            ->assertSee('1 catalog version')
            ->assertSee('1 technically reviewed')
            ->assertSee('Starter screening question')
            ->assertDontSee('PRIVATE-MATERIALS-QUESTION-DO-NOT-LEAK')
            ->assertDontSee('PRIVATE-DESIGN-QUESTION-DO-NOT-LEAK')
            ->assertDontSee('PRIVATE-CATALOG-TITLE')
            ->assertDontSee('PRIVATE-SOURCE-ID')
            ->assertDontSee('TEST-MAT-CCR8A');
        $this->assertSame($before, DB::table('audit_logs')->count());
        $this->assertDatabaseCount('ccr_sme_responses', 0);
    }

    public function test_empty_area_catalog_shows_clear_blocker(): void
    {
        [, $sme, , $assignment] = $this->fixture();
        $this->actingAs($sme)->get(route('ccr.sme-drafts.edit', $assignment))
            ->assertOk()->assertSee('NO_CATALOG_VERSION')
            ->assertSee('NOT_RELEASED')->assertSee('0 catalog versions');
    }

    public function test_other_users_cannot_access_metadata_or_question_text(): void
    {
        [$owner, $sme, $other, $assignment] = $this->fixture();
        $this->catalogVersion('materials', 'TEST-MAT-CCR8A', 'reviewed', 'PRIVATE-MATERIALS-QUESTION-DO-NOT-LEAK');
        $this->actingAs($other)->get(route('ccr.sme-drafts.edit', $assignment))->assertForbidden();
        $this->actingAs($owner)->get(route('ccr.sme-drafts.edit', $assignment))->assertForbidden();
        auth()->logout();
        $this->get(route('ccr.sme-drafts.edit', $assignment))->assertRedirect();
    }

    public function test_existing_sme_draft_save_still_works_without_questionnaire_binding(): void
    {
        [, $sme, , $assignment] = $this->fixture();
        $this->catalogVersion('materials', 'TEST-MAT-CCR8A', 'reviewed', 'PRIVATE-MATERIALS-QUESTION-DO-NOT-LEAK');
        $this->actingAs($sme)->post(route('ccr.sme-drafts.save', $assignment), [
            'answer' => 'uncertain', 'impact_conclusion' => 'further_assessment',
            'rationale' => 'Synthetic material change needs additional laboratory verification.',
            'evidence_references' => 'TEST-MAT-DOC-01',
        ])->assertRedirect();
        $this->assertDatabaseHas('ccr_sme_responses', ['ccr_sme_assignment_id' => $assignment, 'answer' => 'uncertain']);
        $this->assertDatabaseHas('ccr_sme_assignments', ['id' => $assignment, 'status' => 'draft']);
    }
}
