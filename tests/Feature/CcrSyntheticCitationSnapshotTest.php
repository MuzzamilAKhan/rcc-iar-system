<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Ccr\CcrSyntheticCitationBinding;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CcrSyntheticCitationSnapshotTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    private function user(string $role): User
    {
        $user = User::factory()->create(['is_active'=>true]);
        $user->assignRole($role);
        return $user;
    }

    private function fixture(): array
    {
        $admin = $this->user('super-admin');
        $sme = $this->user('local-ra');
        $now = now('UTC');
        $ccr = DB::table('change_control_records')->insertGetId([
            'ccr_number'=>'CCR-TEST-13','created_by'=>$admin->id,'title'=>'Synthetic test change',
            'change_type'=>'materials','current_state'=>'TEST A','proposed_state'=>'TEST B',
            'reason_for_change'=>'Synthetic readiness test','change_duration'=>'permanent',
            'status'=>'draft','created_at'=>$now,'updated_at'=>$now,
        ]);
        $assignment = DB::table('ccr_sme_assignments')->insertGetId([
            'change_control_record_id'=>$ccr,'area_code'=>'design',
            'assigned_to_user_id'=>$sme->id,'assigned_by_user_id'=>$admin->id,
            'status'=>'assigned','assigned_at'=>$now,'created_at'=>$now,'updated_at'=>$now,
        ]);
        $draft = DB::table('ccr_ai_assessment_drafts')->insertGetId([
            'ccr_sme_assignment_id'=>$assignment,'created_by_user_id'=>$sme->id,
            'mode'=>'simulated','model_identifier'=>'DETERMINISTIC_SIMULATOR',
            'prompt_version'=>'synthetic-v1','status'=>'draft','suggested_answer'=>'uncertain',
            'suggested_conclusion'=>'further_assessment','suggested_rationale'=>'Synthetic only, no evidence.',
            'suggested_actions'=>'Human review required.','evidence_state'=>'NO_VERIFIED_CITATIONS',
            'created_at'=>$now,'updated_at'=>$now,
        ]);
        return compact('admin','sme','ccr','assignment','draft');
    }

    private function claim(array $f, string $slot = 'human_rationale'): void
    {
        $now=now('UTC');
        DB::table('ccr_ai_evidence_claims')->insert([
            'draft_id'=>$f['draft'],'recorded_by_user_id'=>$f['sme']->id,'claim_slot'=>$slot,
            'source_class'=>'synthetic_test_reference','reference_code'=>'TEST-EVID-'.($slot==='human_rationale'?'001':'002'),
            'source_revision'=>'TEST-REV-A','jurisdiction'=>'EU','locator'=>'TEST-LOC-SECTION-01',
            'status'=>'metadata_checked','created_at'=>$now,'updated_at'=>$now,
        ]);
    }

    private function excerpt(array $f, string $text = 'TEST: Fictional design process requires documented verification.'): int
    {
        $now=now('UTC');
        $version=DB::table('ccr_kb_document_versions')->insertGetId([
            'document_code'=>'TEST-KB-13','version'=>1,'title'=>'Synthetic reference metadata',
            'document_type'=>'sop','source_identifier'=>'TEST-SOP-13','source_revision'=>'TEST-REV-A',
            'jurisdiction'=>'eu','area_code'=>'design','confidentiality'=>'internal',
            'rights_basis'=>'not_recorded','access_scope'=>'admin_qa_only','repository_reference'=>'TEST-VAULT/13',
            'status'=>'technically_reviewed','created_by_user_id'=>$f['admin']->id,
            'created_at'=>$now,'updated_at'=>$now,
        ]);
        return DB::table('ccr_kb_synthetic_excerpts')->insertGetId([
            'kb_version_id'=>$version,'locator'=>'TEST-LOC-SECTION-01',
            'excerpt_text'=>$text,'content_sha256'=>hash('sha256',$text),
            'jurisdiction'=>'eu','area_code'=>'design','status'=>'metadata_checked',
            'created_by_user_id'=>$f['admin']->id,'reviewer_user_id'=>$f['admin']->id,
            'created_at'=>$now,'updated_at'=>$now,
        ]);
    }

    private function ready(): array
    {
        $f=$this->fixture();
        $this->claim($f);
        $this->excerpt($f);
        $qa=$this->user('qa-reviewer');
        return array_merge($f,['qa'=>$qa]);
    }

    private function capture(array $f): int
    {
        $claimId=(int)DB::table('ccr_ai_evidence_claims')->value('id');
        $this->actingAs($f['admin'])->post(route('ccr.ai.citations.store',$f['draft']),[
            'claim_id'=>$claimId,'reviewer_user_id'=>$f['qa']->id,'synthetic_confirmed'=>'1',
        ])->assertRedirect();
        return (int)DB::table('ccr_synthetic_citation_snapshots')->value('id');
    }

    public function test_admin_captures_exact_metadata_snapshot_and_qa_reviews_without_approval(): void
    {
        $f=$this->ready();
        $this->actingAs($f['admin'])->get(route('ccr.ai.citations.index',$f['draft']))
            ->assertOk()->assertSee('Capture immutable synthetic snapshot');
        $id=$this->capture($f);
        $row=DB::table('ccr_synthetic_citation_snapshots')->first();
        $this->assertSame('submitted',$row->status);
        $this->assertSame(hash('sha256', json_encode(app(CcrSyntheticCitationBinding::class)->fields($row),JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)),$row->snapshot_sha256);
        $this->actingAs($f['qa'])->get(route('ccr.ai.citations.queue'))->assertOk()->assertSee('TEST-EVID-001');
        $this->get(route('ccr.ai.citations.show',$id))->assertOk()->assertSee('Record metadata-only decision');
        $this->post(route('ccr.ai.citations.decide',$id),[
            'decision'=>'metadata_checked','review_reason'=>'Fictional citation structural metadata checked only, not real evidence.',
        ])->assertRedirect();
        $this->assertDatabaseHas('ccr_synthetic_citation_snapshots',['id'=>$id,'status'=>'metadata_checked']);
        $this->post(route('ccr.ai.citations.decide',$id),[
            'decision'=>'returned','review_reason'=>'Second review attempt must remain blocked.',
        ])->assertStatus(409);
        $this->assertSame('SYNTHETIC_METADATA_ONLY',app(CcrSyntheticCitationBinding::class)->status(DB::table('ccr_synthetic_citation_snapshots')->first())['state']);
        $this->assertDatabaseCount('ccr_sme_responses',0);
        $this->assertDatabaseHas('ccr_ai_assessment_drafts',['id'=>$f['draft'],'evidence_state'=>'NO_VERIFIED_CITATIONS']);
    }

    public function test_stale_revision_and_hash_tampering_fail_closed(): void
    {
        $f=$this->ready();$id=$this->capture($f);
        $svc=app(CcrSyntheticCitationBinding::class);
        DB::table('ccr_kb_synthetic_excerpts')->update(['content_sha256'=>str_repeat('0',64)]);
        $state=$svc->status(DB::table('ccr_synthetic_citation_snapshots')->first());
        $this->assertContains('SOURCE_INTEGRITY_OR_REVIEW_CHANGED',$state['reasons']);
        $this->actingAs($f['qa'])->post(route('ccr.ai.citations.decide',$id),[
            'decision'=>'metadata_checked','review_reason'=>'Broken source must not be accepted for review.',
        ])->assertStatus(409);
        DB::table('ccr_kb_synthetic_excerpts')->update(['content_sha256'=>hash('sha256','TEST: Fictional design process requires documented verification.')]);
        DB::table('ccr_kb_document_versions')->insert([
            'document_code'=>'TEST-KB-13','version'=>2,'title'=>'New revision', 'document_type'=>'sop',
            'source_identifier'=>'TEST-SOP-13','source_revision'=>'TEST-REV-B','jurisdiction'=>'eu','area_code'=>'design',
            'confidentiality'=>'internal','rights_basis'=>'not_recorded','access_scope'=>'admin_qa_only',
            'repository_reference'=>'TEST-VAULT/14','status'=>'draft','created_by_user_id'=>$f['admin']->id,
            'created_at'=>now('UTC'),'updated_at'=>now('UTC'),
        ]);
        $state=$svc->status(DB::table('ccr_synthetic_citation_snapshots')->first());
        $this->assertContains('STALE_OR_INVALID_SOURCE_VERSION',$state['reasons']);
        $this->actingAs($f['admin'])->get(route('ccr.ai.citations.index',$f['draft']))->assertOk()->assertSee('STALE_OR_INVALID_SOURCE_VERSION');
    }

    public function test_non_admin_access_and_duplicate_capture_are_blocked(): void
    {
        $f=$this->ready();
        $this->actingAs($f['sme'])->get(route('ccr.ai.citations.index',$f['draft']))->assertForbidden();
        $this->actingAs($f['admin'])->post(route('ccr.ai.citations.store',$f['draft']),[
            'claim_id'=>DB::table('ccr_ai_evidence_claims')->value('id'),'reviewer_user_id'=>$f['qa']->id,
        ])->assertSessionHasErrors('synthetic_confirmed');
        $id=$this->capture($f);
        $this->post(route('ccr.ai.citations.store',$f['draft']),[
            'claim_id'=>DB::table('ccr_ai_evidence_claims')->value('id'),
            'reviewer_user_id'=>$f['qa']->id,'synthetic_confirmed'=>'1',
        ])->assertStatus(409);
        $this->actingAs($f['sme'])->get(route('ccr.ai.citations.show',$id))->assertForbidden();
        $other=$this->user('qa-reviewer');
        $this->actingAs($other)->get(route('ccr.ai.citations.show',$id))->assertForbidden();
        $this->assertDatabaseCount('ccr_synthetic_citation_snapshots',1);
    }
}
