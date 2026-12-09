<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CcrQuestionnaireReviewTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    private function user(string $role): User
    {
        $u = User::factory()->create(['is_active' => true]);
        $u->assignRole($role);
        return $u;
    }

    private function draft(User $admin, string $revision): int
    {
        $this->actingAs($admin)->post(route('ccr.questionnaires.store'), [
            'area_code' => 'design', 'catalog_code' => 'TEST-DESIGN',
            'title' => 'Synthetic Design Version '.$revision, 'source_reference' => 'TEST-REF',
            'source_revision' => $revision, 'scope_notes' => 'Test only',
            'questions' => 'Does this synthetic design need verification for '.$revision.'?',
            'content_authorized' => '1',
        ])->assertRedirect(route('ccr.questionnaires.index'));
        return (int) DB::table('ccr_questionnaire_versions')->where('source_revision', $revision)->value('id');
    }

    public function test_admin_submits_latest_draft_to_independent_qa_and_comparison_is_scoped(): void
    {
        $admin = $this->user('super-admin');
        $qa = $this->user('qa-reviewer');
        $other = $this->user('qa-reviewer');
        $ra = $this->user('global-ra');
        $v1 = $this->draft($admin, 'A');
        $v2 = $this->draft($admin, 'B');
        $this->actingAs($admin)->get(route('ccr.questionnaires.review.show', $v2))
            ->assertOk()->assertSee('Version comparison')->assertSee('v1')
            ->assertSee('synthetic design need verification for A')
            ->assertSee('synthetic design need verification for B');
        $this->post(route('ccr.questionnaires.review.submit', $v1), ['reviewer_user_id' => $qa->id])->assertStatus(409);
        $this->post(route('ccr.questionnaires.review.submit', $v2), ['reviewer_user_id' => $admin->id])->assertStatus(422);
        $this->post(route('ccr.questionnaires.review.submit', $v2), ['reviewer_user_id' => $qa->id])->assertRedirect();
        $this->assertDatabaseHas('ccr_questionnaire_versions', ['id' => $v2, 'status' => 'submitted', 'reviewer_user_id' => $qa->id]);
        $this->assertDatabaseHas('ccr_questionnaire_versions', ['id' => $v1, 'status' => 'draft']);
        $this->actingAs($qa)->get(route('ccr.questionnaires.review.queue'))
            ->assertOk()->assertSee('TEST-DESIGN');
        $this->get(route('ccr.questionnaires.review.show', $v2))->assertOk();
        $this->actingAs($other)->get(route('ccr.questionnaires.review.show', $v2))->assertForbidden();
        $this->actingAs($ra)->get(route('ccr.questionnaires.review.show', $v2))->assertForbidden();
        $this->get(route('ccr.questionnaires.review.queue'))->assertForbidden();
    }

    public function test_technical_review_does_not_authorize_and_is_single_decision(): void
    {
        $admin = $this->user('super-admin');
        $qa = $this->user('qa-reviewer');
        $id = $this->draft($admin, 'A');
        $this->actingAs($admin)->post(route('ccr.questionnaires.review.submit', $id), ['reviewer_user_id' => $qa->id])->assertRedirect();
        $this->actingAs($qa)->post(route('ccr.questionnaires.review.decide', $id), [
            'decision' => 'reviewed', 'review_comment' => 'Technically checked synthetic questionnaire for completeness only.',
        ])->assertRedirect();
        $this->assertDatabaseHas('ccr_questionnaire_versions', ['id' => $id, 'status' => 'reviewed']);
        $this->post(route('ccr.questionnaires.review.decide', $id), [
            'decision' => 'reviewed', 'review_comment' => 'Repeat review must not be allowed.',
        ])->assertStatus(409);
        $this->assertSame(1, DB::table('audit_logs')->where('action', 'ccr.questionnaire.technical_review')->count());
        $audit = DB::table('audit_logs')->where('action', 'ccr.questionnaire.technical_review')->first();
        $this->assertStringNotContainsString('Technically checked synthetic', $audit->new_values);
        $this->actingAs($admin)->get(route('ccr.questionnaires.index'))->assertOk()->assertSee('REVIEWED');
        $this->assertDatabaseHas('ccr_questionnaire_versions', ['id' => $id, 'effective_date' => null]);
    }

    public function test_returned_version_stays_immutable_and_requires_new_draft(): void
    {
        $admin = $this->user('super-admin');
        $qa = $this->user('qa-reviewer');
        $v1 = $this->draft($admin, 'A');
        $this->actingAs($admin)->post(route('ccr.questionnaires.review.submit', $v1), ['reviewer_user_id' => $qa->id])->assertRedirect();
        $this->actingAs($qa)->post(route('ccr.questionnaires.review.decide', $v1), [
            'decision' => 'returned', 'review_comment' => 'Please add a second synthetic design question for completeness.',
        ])->assertRedirect();
        $this->actingAs($admin)->post(route('ccr.questionnaires.review.submit', $v1), ['reviewer_user_id' => $qa->id])->assertStatus(409);
        $v2 = $this->draft($admin, 'B');
        $this->assertDatabaseHas('ccr_questionnaire_versions', ['id' => $v1, 'status' => 'returned']);
        $this->assertDatabaseHas('ccr_questionnaire_versions', ['id' => $v2, 'status' => 'draft']);
    }

    public function test_unknown_creator_provenance_and_inactive_reviewer_block_submission(): void
    {
        $admin = $this->user('super-admin');
        $qa = $this->user('qa-reviewer');
        $id = $this->draft($admin, 'A');
        DB::table('ccr_questionnaire_versions')->where('id', $id)->update(['created_by_user_id' => null]);
        $this->actingAs($admin)->post(route('ccr.questionnaires.review.submit', $id), ['reviewer_user_id' => $qa->id])->assertStatus(409);
        DB::table('ccr_questionnaire_versions')->where('id', $id)->update(['created_by_user_id' => $admin->id]);
        $qa->update(['is_active' => false]);
        $this->post(route('ccr.questionnaires.review.submit', $id), ['reviewer_user_id' => $qa->id])->assertStatus(422);
        $this->assertDatabaseHas('ccr_questionnaire_versions', ['id' => $id, 'status' => 'draft']);
        $this->assertSame(0, DB::table('audit_logs')->where('action', 'ccr.questionnaire.submitted')->count());
    }
}
