<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Ccr\CcrSyntheticRetrievalReadiness;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CcrSyntheticRetrievalReadinessTest extends TestCase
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

    public function test_super_admin_sees_fail_closed_read_only_diagnostic_without_sources(): void
    {
        $f=$this->fixture();
        $this->actingAs($f['admin'])->get(route('ccr.ai.retrieval.readiness',$f['draft']))
            ->assertOk()->assertSee('NO_VERIFIED_CITATIONS')->assertSee('AI NOT ENABLED')
            ->assertSee('HUMAN_RATIONALE_WITHOUT_MATCHED_REFERENCE');
        $this->assertDatabaseCount('ccr_ai_evidence_claims',0);
        $this->assertDatabaseCount('ccr_sme_responses',0);
        $this->assertDatabaseCount('audit_logs',0);
        $this->actingAs($f['sme'])->get(route('ccr.ai.retrieval.readiness',$f['draft']))->assertForbidden();
    }

    public function test_exact_synthetic_metadata_match_never_becomes_real_citation(): void
    {
        $f=$this->fixture(); $this->claim($f); $this->claim($f,'human_actions');
        $this->excerpt($f);
        $report=app(CcrSyntheticRetrievalReadiness::class)->forDraft($f['draft']);
        $this->assertSame(2,$report['synthetic_metadata_matches']);
        $this->assertFalse($report['ai_eligible']);
        $this->assertSame(0,$report['real_verified_citations']);
        $this->assertContains('EVIDENCE_GROUNDED_AI_NOT_ENABLED',$report['blockers']);
        $this->actingAs($f['admin'])->get(route('ccr.ai.retrieval.readiness',$f['draft']))
            ->assertOk()->assertSee('SYNTHETIC_METADATA_MATCH_ONLY')
            ->assertSee('TEST-KB-13')->assertDontSee('Fictional design process requires');
        $this->assertDatabaseCount('ccr_sme_responses',0);
    }

    public function test_hash_tampering_blocks_match_and_never_leaks_text(): void
    {
        $f=$this->fixture(); $this->claim($f);
        $id=$this->excerpt($f);
        DB::table('ccr_kb_synthetic_excerpts')->where('id',$id)->update(['content_sha256'=>str_repeat('0',64)]);
        $report=app(CcrSyntheticRetrievalReadiness::class)->forDraft($f['draft']);
        $this->assertSame(0,$report['synthetic_metadata_matches']);
        $this->assertContains('SOURCE_INTEGRITY_MISMATCH',$report['blockers']);
        $this->actingAs($f['admin'])->get(route('ccr.ai.retrieval.readiness',$f['draft']))
            ->assertOk()->assertSee('SOURCE_INTEGRITY_MISMATCH')->assertDontSee('Fictional design process requires');
    }
}
