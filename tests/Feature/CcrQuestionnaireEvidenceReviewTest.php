<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class CcrQuestionnaireEvidenceReviewTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    private function user(string $role): User
    {
        $u = User::factory()->create(['is_active'=>true]);
        $u->assignRole($role);
        return $u;
    }

    private function fixture(User $admin,string $revision='Rev B'): array
    {
        $this->actingAs($admin)->post(route('ccr.questionnaires.store'),[
            'area_code'=>'design','catalog_code'=>'TEST-CCR7F','title'=>'Synthetic technical draft',
            'source_reference'=>'TEST-SOURCE','source_revision'=>'Rev B',
            'questions'=>'Does synthetic test design evidence support this change?',
            'content_authorized'=>'1',
        ])->assertRedirect();
        $id=(int)DB::table('ccr_questionnaire_versions')->where('catalog_code','TEST-CCR7F')->value('id');
        $this->post(route('ccr.questionnaires.evidence.store',$id),[
            'document_identifier'=>'TEST-SOURCE','document_revision'=>$revision,
            'evidence_reference'=>'TEST-EV-001','custodian'=>'Synthetic QA','reference_location'=>'TEST-VAULT/QA/001',
            'source_checked_on'=>now()->toDateString(),'metadata_only_confirmation'=>'1',
        ])->assertRedirect();
        $eid=(int)DB::table('ccr_questionnaire_source_evidence')->where('questionnaire_version_id',$id)->value('id');
        return [$id,$eid];
    }

    public function test_independent_qa_verifies_metadata_but_no_release(): void
    {
        $admin=$this->user('super-admin');$qa=$this->user('qa-reviewer');
        [$id,$eid]=$this->fixture($admin);
        $this->actingAs($admin)->get(route('ccr.questionnaires.evidence.review.show',$eid))->assertOk()->assertSee('MATCH');
        $this->post(route('ccr.questionnaires.evidence.review.submit',$eid),['reviewer_user_id'=>$qa->id])->assertRedirect();
        $this->assertDatabaseHas('ccr_questionnaire_source_evidence',['id'=>$eid,'status'=>'submitted','reviewer_user_id'=>$qa->id]);
        $this->actingAs($qa)->get(route('ccr.questionnaires.evidence.review.queue'))->assertOk()->assertSee('TEST-EV-001');
        $this->get(route('ccr.questionnaires.evidence.review.show',$eid))->assertOk();
        $this->post(route('ccr.questionnaires.evidence.review.decide',$eid),[
            'decision'=>'verified','review_comment'=>'Synthetic evidence metadata matched the questionnaire source fields.',
        ])->assertRedirect();
        $this->assertDatabaseHas('ccr_questionnaire_source_evidence',['id'=>$eid,'status'=>'verified','reviewed_by_user_id'=>$qa->id]);
        $this->post(route('ccr.questionnaires.evidence.review.decide',$eid),[
            'decision'=>'verified','review_comment'=>'Duplicate metadata review must be rejected.',
        ])->assertStatus(409);
        $this->actingAs($admin)->get(route('ccr.questionnaires.readiness',$id))->assertOk()->assertSee('NOT_RELEASED')->assertSee('VERIFIED');
        $this->assertDatabaseHas('ccr_questionnaire_versions',['id'=>$id,'status'=>'draft','effective_date'=>null]);
        $audit=DB::table('audit_logs')->where('action','ccr.questionnaire.source_evidence_metadata_review')->first();
        $this->assertNotNull($audit);
        $this->assertStringNotContainsString('Synthetic evidence metadata matched',(string)$audit->new_values);
    }

    public function test_revision_mismatch_blocks_submission_and_self_review(): void
    {
        $admin=$this->user('super-admin');$qa=$this->user('qa-reviewer');
        [$id,$eid]=$this->fixture($admin,'Rev A');
        $this->actingAs($admin)->post(route('ccr.questionnaires.evidence.review.submit',$eid),['reviewer_user_id'=>$qa->id])->assertStatus(409);
        $this->post(route('ccr.questionnaires.evidence.review.submit',$eid),['reviewer_user_id'=>$admin->id])->assertStatus(409);
        $this->assertDatabaseHas('ccr_questionnaire_source_evidence',['id'=>$eid,'status'=>'draft']);
        $this->actingAs($admin)->get(route('ccr.questionnaires.readiness',$id))->assertOk()->assertSee('REVISION_MISMATCH');
    }

    public function test_unassigned_qa_and_global_ra_have_no_access(): void
    {
        $admin=$this->user('super-admin');$qa=$this->user('qa-reviewer');$other=$this->user('qa-reviewer');$ra=$this->user('global-ra');
        [$id,$eid]=$this->fixture($admin);
        $this->actingAs($admin)->post(route('ccr.questionnaires.evidence.review.submit',$eid),['reviewer_user_id'=>$qa->id])->assertRedirect();
        $this->actingAs($other)->get(route('ccr.questionnaires.evidence.review.show',$eid))->assertForbidden();
        $this->actingAs($ra)->get(route('ccr.questionnaires.evidence.review.show',$eid))->assertForbidden();
        $this->get(route('ccr.questionnaires.evidence.review.queue'))->assertForbidden();
        $this->post(route('ccr.questionnaires.evidence.review.decide',$eid),['decision'=>'verified','review_comment'=>'Unauthorized attempt must be blocked.'])->assertForbidden();
        auth()->logout();
        $this->get(route('ccr.questionnaires.evidence.review.show',$eid))->assertRedirect();
    }

    public function test_return_is_final_without_mutating_evidence_or_questionnaire(): void
    {
        $admin=$this->user('super-admin');$qa=$this->user('qa-reviewer');
        [$id,$eid]=$this->fixture($admin);
        $this->actingAs($admin)->post(route('ccr.questionnaires.evidence.review.submit',$eid),['reviewer_user_id'=>$qa->id])->assertRedirect();
        $this->actingAs($qa)->post(route('ccr.questionnaires.evidence.review.decide',$eid),[
            'decision'=>'returned','review_comment'=>'Please record a separate new synthetic evidence reference for correction.',
        ])->assertRedirect();
        $this->assertDatabaseHas('ccr_questionnaire_source_evidence',['id'=>$eid,'status'=>'returned']);
        $this->actingAs($admin)->post(route('ccr.questionnaires.evidence.review.submit',$eid),['reviewer_user_id'=>$qa->id])->assertStatus(409);
        $this->assertDatabaseHas('ccr_questionnaire_versions',['id'=>$id,'status'=>'draft']);
    }
}
