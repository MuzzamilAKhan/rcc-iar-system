<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Ccr\CcrSyntheticEvidenceDossier;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CcrSyntheticEvidenceDossierTest extends TestCase
{
    use RefreshDatabase;
    protected function setUp(): void { parent::setUp(); $this->seed(RolesAndPermissionsSeeder::class); }
    private function account(string $role): User {
        $user=User::factory()->create(['is_active'=>true]); $user->assignRole($role); return $user;
    }
    private function fixture(): array {
        $admin=$this->account('super-admin'); $sme=$this->account('local-ra'); $qa=$this->account('qa-reviewer'); $now=now('UTC');
        $ccr=DB::table('change_control_records')->insertGetId([
            'ccr_number'=>'CCR-TEST-15','created_by'=>$admin->id,'title'=>'TEST synthetic dossier',
            'change_type'=>'materials','current_state'=>'TEST old','proposed_state'=>'TEST new',
            'reason_for_change'=>'TEST only','change_duration'=>'permanent','status'=>'draft',
            'created_at'=>$now,'updated_at'=>$now,
        ]);
        $assignment=DB::table('ccr_sme_assignments')->insertGetId([
            'change_control_record_id'=>$ccr,'area_code'=>'manufacturing','assigned_to_user_id'=>$sme->id,
            'assigned_by_user_id'=>$admin->id,'status'=>'assigned','assigned_at'=>$now,'created_at'=>$now,'updated_at'=>$now,
        ]);
        $draft=DB::table('ccr_ai_assessment_drafts')->insertGetId([
            'ccr_sme_assignment_id'=>$assignment,'created_by_user_id'=>$sme->id,'mode'=>'simulated',
            'model_identifier'=>'DETERMINISTIC_SIMULATOR','prompt_version'=>'synthetic-v1','status'=>'submitted',
            'suggested_answer'=>'uncertain','suggested_conclusion'=>'further_assessment',
            'suggested_rationale'=>'TEST no actual evidence','suggested_actions'=>'TEST review required',
            'human_answer'=>'uncertain','human_conclusion'=>'further_assessment',
            'human_rationale'=>'TEST independent fictional manufacturing rationale that is at least thirty characters.',
            'human_actions'=>'TEST independently record follow-up actions.',
            'human_notes'=>'TEST no real sources or citation validity.',
            'evidence_state'=>'NO_VERIFIED_CITATIONS','created_at'=>$now,'updated_at'=>$now,
        ]);
        return compact('admin','sme','qa','draft');
    }
    public function test_dossier_is_read_only_fail_closed_and_admin_only(): void {
        $f=$this->fixture();
        $this->actingAs($f['admin'])->get(route('ccr.ai.dossier.show',$f['draft']))
            ->assertOk()->assertSee('HUMAN_RATIONALE_CLAIM_MISSING')->assertSee('AI eligibility:')
            ->assertSee('NOT AUTHORIZED')->assertDontSee('TEST independently record follow-up actions.');
        $report=app(CcrSyntheticEvidenceDossier::class)->forDraft($f['draft']);
        $this->assertFalse($report['technical_coverage']); $this->assertFalse($report['ai_eligible']);
        $this->assertSame(0,$report['real_verified_citations']);
        $this->assertDatabaseCount('audit_logs',0);
        $this->actingAs($f['sme'])->get(route('ccr.ai.dossier.show',$f['draft']))->assertForbidden();
        $this->actingAs($f['qa'])->get(route('ccr.ai.dossier.show',$f['draft']))->assertForbidden();
    }
    public function test_complete_synthetic_snapshots_remain_unapproved_and_stale_state_changes_fingerprint(): void {
        $f=$this->fixture(); $now=now('UTC');
        $version=DB::table('ccr_kb_document_versions')->insertGetId([
            'document_code'=>'TEST-KB-15','version'=>1,'title'=>'TEST source', 'document_type'=>'sop',
            'source_identifier'=>'TEST-SOP-15','source_revision'=>'TEST-REV-A','jurisdiction'=>'eu','area_code'=>'manufacturing',
            'confidentiality'=>'internal','rights_basis'=>'not_recorded','access_scope'=>'admin_qa_only',
            'repository_reference'=>'TEST-VAULT/15','status'=>'technically_reviewed','created_by_user_id'=>$f['admin']->id,
            'created_at'=>$now,'updated_at'=>$now,
        ]);
        $binding=app(\App\Services\Ccr\CcrSyntheticCitationBinding::class);
        foreach (['human_rationale','human_actions'] as $idx=>$slot) {
            $loc='TEST-LOC-SECTION-0'.($idx+1); $text='TEST: Fictional controlled procedure for testing only '.$loc;
            $claim=DB::table('ccr_ai_evidence_claims')->insertGetId([
                'draft_id'=>$f['draft'],'recorded_by_user_id'=>$f['sme']->id,'claim_slot'=>$slot,
                'source_class'=>'synthetic_test_reference','reference_code'=>'TEST-EVID-00'.($idx+1),
                'source_revision'=>'TEST-REV-A','jurisdiction'=>'EU','locator'=>$loc,'status'=>'metadata_checked',
                'created_at'=>$now,'updated_at'=>$now,
            ]);
            $excerpt=DB::table('ccr_kb_synthetic_excerpts')->insertGetId([
                'kb_version_id'=>$version,'locator'=>$loc,'excerpt_text'=>$text,'content_sha256'=>hash('sha256',$text),
                'jurisdiction'=>'eu','area_code'=>'manufacturing','status'=>'metadata_checked',
                'created_by_user_id'=>$f['admin']->id,'reviewer_user_id'=>$f['qa']->id,
                'created_at'=>$now,'updated_at'=>$now,
            ]);
            $fields=[
                'draft_id'=>$f['draft'],'claim_id'=>$claim,'excerpt_id'=>$excerpt,'kb_version_id'=>$version,
                'document_code'=>'TEST-KB-15','document_version'=>1,'claim_slot'=>$slot,
                'reference_code'=>'TEST-EVID-00'.($idx+1),'source_revision'=>'TEST-REV-A',
                'jurisdiction'=>'EU','area_code'=>'manufacturing','locator'=>$loc,'source_sha256'=>hash('sha256',$text),
            ];
            DB::table('ccr_synthetic_citation_snapshots')->insert(array_merge($fields,[
                'snapshot_sha256'=>$binding->fingerprint($fields),'status'=>'metadata_checked',
                'created_by_user_id'=>$f['admin']->id,'reviewer_user_id'=>$f['qa']->id,
                'reviewed_by_user_id'=>$f['qa']->id,'reviewed_at'=>$now,'created_at'=>$now,'updated_at'=>$now,
            ]));
        }
        $svc=app(CcrSyntheticEvidenceDossier::class);
        $before=$svc->forDraft($f['draft']);
        $this->assertTrue($before['technical_coverage']); $this->assertSame(2,$before['checked_current']);
        $this->assertFalse($before['ai_eligible']); $this->assertFalse($before['release_authorized']);
        $this->actingAs($f['admin'])->get(route('ccr.ai.dossier.show',$f['draft']))
            ->assertOk()->assertSee('YES — SYNTHETIC ONLY')->assertDontSee('Fictional controlled procedure for testing only');
        DB::table('ccr_kb_document_versions')->insert([
            'document_code'=>'TEST-KB-15','version'=>2,'title'=>'TEST newer version','document_type'=>'sop',
            'source_identifier'=>'TEST-SOP-15','source_revision'=>'TEST-REV-B','jurisdiction'=>'eu',
            'area_code'=>'manufacturing','confidentiality'=>'internal','rights_basis'=>'not_recorded',
            'access_scope'=>'admin_qa_only','repository_reference'=>'TEST-VAULT/15B','status'=>'draft',
            'created_by_user_id'=>$f['admin']->id,'created_at'=>$now,'updated_at'=>$now,
        ]);
        $after=$svc->forDraft($f['draft']);
        $this->assertFalse($after['technical_coverage']);
        $this->assertContains('STALE_OR_INVALID_SOURCE_VERSION',$after['blockers']);
        $this->assertNotSame($before['fingerprint'],$after['fingerprint']);
    }
}
