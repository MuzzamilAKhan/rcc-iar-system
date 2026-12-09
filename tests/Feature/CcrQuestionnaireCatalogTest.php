<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Ccr\CcrQuestionnaireCatalog;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CcrQuestionnaireCatalogTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_super_admin_gets_empty_read_only_sixteen_area_catalog(): void
    {
        $admin = User::factory()->create(['is_active' => true]);
        $admin->assignRole('super-admin');
        $auditBefore = DB::table('audit_logs')->count();
        $this->actingAs($admin)->get(route('ccr.questionnaires.index'))
            ->assertOk()->assertSee('Controlled assessment questionnaire library')
            ->assertSee('No controlled questionnaire version imported');
        $report = app(CcrQuestionnaireCatalog::class)->inspect();
        $this->assertCount(16, $report['areas']);
        $this->assertSame(0, $report['version_count']);
        $this->assertFalse($report['activation_allowed']);
        $this->assertFalse($report['ai_generation_allowed']);
        $this->assertSame($auditBefore, DB::table('audit_logs')->count());
    }

    public function test_other_roles_and_guest_cannot_view_question_text(): void
    {
        $ra = User::factory()->create(['is_active' => true]);
        $ra->assignRole('global-ra');
        $this->get(route('ccr.questionnaires.index'))->assertRedirect();
        $this->actingAs($ra)->get(route('ccr.questionnaires.index'))->assertForbidden();
    }

    public function test_synthetic_versioned_question_metadata_is_preview_only(): void
    {
        $admin = User::factory()->create(['is_active' => true]);
        $admin->assignRole('super-admin');
        $now = now('UTC');
        $first = DB::table('ccr_questionnaire_versions')->insertGetId([
            'catalog_code' => 'TEST-DESIGN', 'version' => 1, 'area_code' => 'design',
            'title' => 'Synthetic design assessment', 'status' => 'draft',
            'source_reference' => 'TEST-SOURCE', 'source_revision' => 'A',
            'created_at' => $now, 'updated_at' => $now,
        ]);
        $second = DB::table('ccr_questionnaire_versions')->insertGetId([
            'catalog_code' => 'TEST-DESIGN', 'version' => 2, 'area_code' => 'design',
            'title' => 'Synthetic design assessment', 'status' => 'draft',
            'source_reference' => 'TEST-SOURCE', 'source_revision' => 'B',
            'created_at' => $now, 'updated_at' => $now,
        ]);
        DB::table('ccr_questionnaire_questions')->insert([
            'questionnaire_version_id' => $second, 'question_key' => 'TEST-Q1',
            'sort_order' => 1, 'question_text' => 'Synthetic test question only?',
            'response_type' => 'yes_no_uncertain', 'is_required' => true,
            'created_at' => $now, 'updated_at' => $now,
        ]);
        $report = app(CcrQuestionnaireCatalog::class)->inspect();
        $this->assertSame(2, $report['version_count']);
        $this->assertSame(1, $report['question_count']);
        $this->assertSame(2, (int) $report['areas'][0]['versions'][0]['version']->version);
        $this->assertSame(1, (int) $report['areas'][0]['versions'][1]['version']->version);
        $this->actingAs($admin)->get(route('ccr.questionnaires.index'))
            ->assertOk()->assertSee('Synthetic test question only?')->assertSee('TEST-SOURCE');
        $this->assertDatabaseHas('ccr_questionnaire_versions', ['id' => $first, 'status' => 'draft']);
        $this->assertDatabaseCount('ccr_questionnaire_questions', 1);
        $this->assertFalse($report['activation_allowed']);
    }
}
