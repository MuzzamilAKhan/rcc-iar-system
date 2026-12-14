<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Ccr\CcrQuestionnaireReleaseReadiness;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CcrQuestionnaireReleaseReadinessTest extends TestCase
{
    use RefreshDatabase;
    protected function setUp(): void { parent::setUp(); $this->seed(RolesAndPermissionsSeeder::class); }

    private function admin(): User
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole('super-admin');
        return $user;
    }

    private function draft(User $admin, string $revision, string $questions): int
    {
        $this->actingAs($admin)->post(route('ccr.questionnaires.store'), [
            'area_code' => 'design', 'catalog_code' => 'TEST-SOURCE-GOV', 'title' => 'Synthetic test questionnaire',
            'source_reference' => 'TEST-REF', 'source_revision' => $revision,
            'questions' => $questions, 'content_authorized' => '1',
        ])->assertRedirect();
        return (int) DB::table('ccr_questionnaire_versions')->where('source_revision', $revision)->value('id');
    }

    public function test_admin_readiness_is_advisory_and_read_only(): void
    {
        $admin = $this->admin();
        $id = $this->draft($admin, 'A', 'Does this synthetic question need verification?');
        $before = DB::table('audit_logs')->count();
        $report = app(CcrQuestionnaireReleaseReadiness::class)->inspect($id);
        $this->assertSame('CONSISTENT_METADATA', $report['trace_status']);
        $this->assertSame('NOT_RELEASED', $report['authorization_status']);
        $this->assertFalse($report['release_allowed']);
        $this->assertFalse($report['ai_generation_allowed']);
        $this->actingAs($admin)->get(route('ccr.questionnaires.readiness', $id))->assertOk()->assertSee('NOT_RELEASED');
        $this->assertSame($before, DB::table('audit_logs')->count());
    }

    public function test_audit_mismatch_and_missing_source_are_flagged(): void
    {
        $admin = $this->admin();
        $id = $this->draft($admin, 'A', 'Is this synthetic test question supported?');
        DB::table('ccr_questionnaire_versions')->where('id', $id)->update(['source_revision' => '', 'created_by_user_id' => null]);
        $report = app(CcrQuestionnaireReleaseReadiness::class)->inspect($id);
        $this->assertSame('REQUIRES_REVIEW', $report['trace_status']);
        $this->assertStringContainsString('Source document revision missing', implode(' ', $report['issues']));
        $this->assertStringContainsString('Draft creator provenance missing', implode(' ', $report['issues']));
        $this->assertFalse($report['release_allowed']);
    }

    public function test_comparison_identifies_insertions_without_false_shifted_changes(): void
    {
        $admin = $this->admin();
        $q1 = 'Does the design need synthetic verification?';
        $q2 = 'Are synthetic risk controls impacted?';
        $q3 = 'Is an added synthetic usability assessment required?';
        $this->draft($admin, 'A', $q1."\n".$q2);
        $id = $this->draft($admin, 'B', $q1."\n".$q3."\n".$q2);
        $report = app(CcrQuestionnaireReleaseReadiness::class)->inspect($id);
        $this->assertSame(['unchanged' => 2, 'added' => 1, 'removed' => 0], $report['counts']);
        $this->assertSame(['unchanged', 'added', 'unchanged'], array_column($report['comparison'], 'kind'));
        $this->assertSame('NOT_RELEASED', $report['authorization_status']);
    }

    public function test_unrelated_role_and_guest_cannot_open_source_report(): void
    {
        $admin = $this->admin();
        $id = $this->draft($admin, 'A', 'Is synthetic evidence available for review?');
        $ra = User::factory()->create(['is_active' => true]);
        $ra->assignRole('global-ra');
        $this->actingAs($ra)->get(route('ccr.questionnaires.readiness', $id))->assertForbidden();
        auth()->logout();
        $this->get(route('ccr.questionnaires.readiness', $id))->assertRedirect();
    }
}
