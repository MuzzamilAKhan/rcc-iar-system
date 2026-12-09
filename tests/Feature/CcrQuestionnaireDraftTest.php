<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CcrQuestionnaireDraftTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    private function admin(): User
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole('super-admin');
        return $user;
    }

    private function payload(array $overrides = []): array
    {
        return array_replace([
            'area_code' => 'design', 'catalog_code' => 'TEST-DESIGN',
            'title' => 'Synthetic design draft', 'source_reference' => 'TEST-SOURCE',
            'source_revision' => 'A', 'scope_notes' => 'Synthetic local UAT',
            'questions' => "Does the synthetic design change affect dimensions?\nIs a synthetic verification check needed?",
            'content_authorized' => '1',
        ], $overrides);
    }

    public function test_super_admin_can_create_draft_with_metadata_only_audit(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->get(route('ccr.questionnaires.create'))->assertOk()
            ->assertSee('Save draft version only');
        $this->post(route('ccr.questionnaires.store'), $this->payload())
            ->assertRedirect(route('ccr.questionnaires.index'));
        $this->assertDatabaseHas('ccr_questionnaire_versions', ['catalog_code' => 'TEST-DESIGN',
            'version' => 1, 'status' => 'draft', 'effective_date' => null]);
        $this->assertDatabaseCount('ccr_questionnaire_questions', 2);
        $audit = DB::table('audit_logs')->where('action', 'ccr.questionnaire.draft_created')->first();
        $this->assertNotNull($audit);
        $this->assertSame($admin->id, (int) $audit->actor_user_id);
        $this->assertStringNotContainsString('synthetic design change', (string) $audit->new_values);
        $this->actingAs($admin)->get(route('ccr.questionnaires.index'))
            ->assertOk()->assertSee('Does the synthetic design change affect dimensions?')
            ->assertSee('v1');
    }

    public function test_second_save_creates_new_version_without_overwriting_first(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->post(route('ccr.questionnaires.store'), $this->payload())->assertRedirect();
        $this->post(route('ccr.questionnaires.store'), $this->payload([
            'source_revision' => 'B', 'questions' => 'Does the second synthetic version require another check?',
        ]))->assertRedirect();
        $this->assertDatabaseHas('ccr_questionnaire_versions', ['catalog_code' => 'TEST-DESIGN', 'version' => 1, 'source_revision' => 'A']);
        $this->assertDatabaseHas('ccr_questionnaire_versions', ['catalog_code' => 'TEST-DESIGN', 'version' => 2, 'source_revision' => 'B']);
        $this->assertDatabaseCount('ccr_questionnaire_questions', 3);
        $this->assertSame(2, DB::table('audit_logs')->where('action','ccr.questionnaire.draft_created')->count());
    }

    public function test_unauthorized_roles_and_guests_cannot_create(): void
    {
        $ra = User::factory()->create(['is_active' => true]);
        $ra->assignRole('global-ra');
        $this->get(route('ccr.questionnaires.create'))->assertRedirect();
        $this->post(route('ccr.questionnaires.store'), $this->payload())->assertRedirect();
        $this->actingAs($ra)->get(route('ccr.questionnaires.create'))->assertForbidden();
        $this->post(route('ccr.questionnaires.store'), $this->payload())->assertForbidden();
        $this->assertDatabaseCount('ccr_questionnaire_versions', 0);
    }

    public function test_invalid_source_scope_and_question_lines_have_no_writes(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->post(route('ccr.questionnaires.store'), $this->payload(['content_authorized' => null]))
            ->assertSessionHasErrors('content_authorized');
        $this->post(route('ccr.questionnaires.store'), $this->payload(['area_code' => 'not-an-area']))
            ->assertSessionHasErrors('area_code');
        $this->post(route('ccr.questionnaires.store'), $this->payload(['questions' => 'short']))
            ->assertSessionHasErrors('questions');
        $this->assertDatabaseCount('ccr_questionnaire_versions', 0);
        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_catalog_code_cannot_move_to_another_area(): void
    {
        $this->actingAs($this->admin())->post(route('ccr.questionnaires.store'), $this->payload())->assertRedirect();
        $this->post(route('ccr.questionnaires.store'), $this->payload(['area_code' => 'materials']))
            ->assertSessionHasErrors('catalog_code');
        $this->assertDatabaseCount('ccr_questionnaire_versions', 1);
    }
}
