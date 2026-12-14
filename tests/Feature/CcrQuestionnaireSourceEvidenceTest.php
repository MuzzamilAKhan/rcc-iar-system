<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CcrQuestionnaireSourceEvidenceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    private function admin(): User
    {
        $admin = User::factory()->create(['is_active' => true]);
        $admin->assignRole('super-admin');
        return $admin;
    }

    private function version(User $admin): int
    {
        $this->actingAs($admin)->post(route('ccr.questionnaires.store'), [
            'area_code' => 'design', 'catalog_code' => 'TEST-EVIDENCE', 'title' => 'Synthetic source evidence test',
            'source_reference' => 'TEST-DOC', 'source_revision' => 'B',
            'questions' => 'Does the synthetic source document support this change?',
            'content_authorized' => '1',
        ])->assertRedirect();
        return (int) DB::table('ccr_questionnaire_versions')->where('catalog_code', 'TEST-EVIDENCE')->value('id');
    }

    private function payload(array $override = []): array
    {
        return array_replace([
            'document_identifier' => 'TEST-DOC',
            'document_revision' => 'B',
            'evidence_reference' => 'TEST-EV-001',
            'custodian' => 'Synthetic QA Custodian',
            'reference_location' => 'TEST-REPOSITORY/QA/001',
            'source_checked_on' => now()->toDateString(),
            'metadata_only_confirmation' => '1',
        ], $override);
    }

    public function test_super_admin_records_draft_metadata_with_restricted_audit(): void
    {
        $admin = $this->admin();
        $id = $this->version($admin);
        $this->actingAs($admin)->get(route('ccr.questionnaires.evidence.show', $id))
            ->assertOk()->assertSee('No source evidence metadata recorded yet');
        $this->post(route('ccr.questionnaires.evidence.store', $id), $this->payload())
            ->assertRedirect(route('ccr.questionnaires.evidence.show', $id));
        $this->assertDatabaseHas('ccr_questionnaire_source_evidence', [
            'questionnaire_version_id' => $id, 'status' => 'draft', 'document_revision' => 'B',
        ]);
        $this->actingAs($admin)->get(route('ccr.questionnaires.evidence.show', $id))
            ->assertOk()->assertSee('TEST-EV-001')->assertSee('TEST-REPOSITORY/QA/001');
        $audit = DB::table('audit_logs')->where('action','ccr.questionnaire.source_evidence_draft_recorded')->first();
        $this->assertNotNull($audit);
        $this->assertStringNotContainsString('TEST-REPOSITORY', (string) $audit->new_values);
        $this->assertStringNotContainsString('Synthetic QA Custodian', (string) $audit->new_values);
        $this->assertDatabaseHas('ccr_questionnaire_versions', ['id' => $id, 'status' => 'draft', 'effective_date' => null]);
    }

    public function test_duplicate_and_invalid_data_do_not_add_rows(): void
    {
        $admin = $this->admin();
        $id = $this->version($admin);
        $this->actingAs($admin)->post(route('ccr.questionnaires.evidence.store', $id), $this->payload())->assertRedirect();
        $this->post(route('ccr.questionnaires.evidence.store', $id), $this->payload())->assertSessionHasErrors('evidence_reference');
        $this->post(route('ccr.questionnaires.evidence.store', $id), $this->payload(['metadata_only_confirmation' => null]))
            ->assertSessionHasErrors('metadata_only_confirmation');
        $this->post(route('ccr.questionnaires.evidence.store', $id), $this->payload([
            'evidence_reference' => 'TEST-EV-002', 'source_checked_on' => now()->addDay()->toDateString(),
        ]))->assertSessionHasErrors('source_checked_on');
        $this->assertDatabaseCount('ccr_questionnaire_source_evidence', 1);
        $this->assertSame(1, DB::table('audit_logs')->where('action', 'ccr.questionnaire.source_evidence_draft_recorded')->count());
    }

    public function test_other_roles_and_guest_cannot_access_or_write(): void
    {
        $admin = $this->admin();
        $id = $this->version($admin);
        $ra = User::factory()->create(['is_active' => true]);
        $ra->assignRole('global-ra');
        $this->actingAs($ra)->get(route('ccr.questionnaires.evidence.show', $id))->assertForbidden();
        $this->post(route('ccr.questionnaires.evidence.store', $id), $this->payload())->assertForbidden();
        auth()->logout();
        $this->get(route('ccr.questionnaires.evidence.show', $id))->assertRedirect();
        $this->post(route('ccr.questionnaires.evidence.store', $id), $this->payload())->assertRedirect();
        $this->assertDatabaseCount('ccr_questionnaire_source_evidence', 0);
    }

    public function test_readiness_reports_evidence_gaps_without_changing_release_status(): void
    {
        $admin = $this->admin();
        $id = $this->version($admin);
        $this->actingAs($admin)->get(route('ccr.questionnaires.readiness', $id))
            ->assertOk()->assertSee('NO_DRAFT_EVIDENCE')->assertSee('NOT_RELEASED');
        $this->post(route('ccr.questionnaires.evidence.store', $id), $this->payload(['document_revision' => 'A']))->assertRedirect();
        $this->get(route('ccr.questionnaires.readiness', $id))
            ->assertOk()->assertSee('REVISION_MISMATCH')->assertSee('NOT_RELEASED');
        $this->assertDatabaseHas('ccr_questionnaire_versions', ['id' => $id, 'status' => 'draft', 'effective_date' => null]);
    }
}
