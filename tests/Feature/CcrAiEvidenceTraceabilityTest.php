<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Ccr\CcrAiEvidenceCoverage;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CcrAiEvidenceTraceabilityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    private function fixture(): array
    {
        $owner=User::factory()->create(['is_active'=>true]); $owner->assignRole('local-ra');
        $admin=User::factory()->create(['is_active'=>true]); $admin->assignRole('super-admin');
        $other=User::factory()->create(['is_active'=>true]); $other->assignRole('local-ra');
        $now=now('UTC');
        $ccr=DB::table('change_control_records')->insertGetId([
            'ccr_number'=>'CCR-EVID-'.uniqid(),'created_by'=>$admin->id,'title'=>'Synthetic fixture',
            'change_type'=>'materials','current_state'=>'Fictional part A','proposed_state'=>'Fictional part B',
            'reason_for_change'=>'Test only','change_duration'=>'permanent','status'=>'draft','created_at'=>$now,'updated_at'=>$now,
        ]);
        $assn=DB::table('ccr_sme_assignments')->insertGetId([
            'change_control_record_id'=>$ccr,'area_code'=>'materials','assigned_to_user_id'=>$owner->id,
            'assigned_by_user_id'=>$admin->id,'status'=>'assigned','assigned_at'=>$now,'created_at'=>$now,'updated_at'=>$now,
        ]);
        $draft=DB::table('ccr_ai_assessment_drafts')->insertGetId([
            'ccr_sme_assignment_id'=>$assn,'created_by_user_id'=>$owner->id,'mode'=>'simulated',
            'model_identifier'=>'DETERMINISTIC_SIMULATOR','prompt_version'=>'synthetic-v1','status'=>'draft',
            'suggested_answer'=>'uncertain','suggested_conclusion'=>'further_assessment',
            'suggested_rationale'=>'Synthetic only; no valid citations available.',
            'suggested_actions'=>'Request evidence; human review required.',
            'evidence_state'=>'NO_VERIFIED_CITATIONS','created_at'=>$now,'updated_at'=>$now,
        ]);
        return compact('owner','admin','other','draft','assn','ccr');
    }

    private function input(string $slot='human_rationale'): array
    {
        return ['claim_slot'=>$slot,'reference_code'=>'TEST-EVID-001','source_revision'=>'TEST-REV-A',
            'jurisdiction'=>'EU','locator'=>'TEST-LOC-SECTION-01','synthetic_acknowledged'=>'1'];
    }

    public function test_sme_can_record_synthetic_mapping_with_no_verification_or_ccr_changes(): void
    {
        $f=$this->fixture();
        $this->actingAs($f['owner'])->get(route('ccr.ai.evidence.index',$f['draft']))->assertOk()->assertSee('NO_VERIFIED_CITATIONS');
        $this->post(route('ccr.ai.evidence.store',$f['draft']),$this->input())->assertRedirect();
        $this->assertDatabaseHas('ccr_ai_evidence_claims',['draft_id'=>$f['draft'],'status'=>'submitted','source_class'=>'synthetic_test_reference']);
        $this->assertDatabaseHas('ccr_ai_assessment_drafts',['id'=>$f['draft'],'evidence_state'=>'NO_VERIFIED_CITATIONS']);
        $this->assertDatabaseHas('change_control_records',['id'=>$f['ccr'],'status'=>'draft']);
        $report=app(CcrAiEvidenceCoverage::class)->forDraft($f['draft']);
        $this->assertSame('UNREVIEWED_SYNTHETIC_REFERENCE',$report['coverage']['human_rationale']['status']);
        $this->assertSame('NO_REFERENCE',$report['coverage']['human_actions']['status']);
    }

    public function test_independent_admin_metadata_review_never_validates_real_citations(): void
    {
        $f=$this->fixture();
        $this->actingAs($f['owner'])->post(route('ccr.ai.evidence.store',$f['draft']),$this->input())->assertRedirect();
        $item=DB::table('ccr_ai_evidence_claims')->value('id');
        $decision=['decision'=>'metadata_checked','review_reason'=>'Fictional reference format reviewed; no source authenticity verified.'];
        $this->actingAs($f['admin'])->post(route('ccr.ai.evidence.decide',$item),$decision)->assertRedirect();
        $this->assertDatabaseHas('ccr_ai_evidence_claims',['id'=>$item,'status'=>'metadata_checked','reviewed_by_user_id'=>$f['admin']->id]);
        $this->post(route('ccr.ai.evidence.decide',$item),$decision)->assertStatus(409);
        $report=app(CcrAiEvidenceCoverage::class)->forDraft($f['draft']);
        $this->assertSame('SYNTHETIC_METADATA_ONLY',$report['coverage']['human_rationale']['status']);
        $this->assertSame('NO_VERIFIED_CITATIONS',$report['state']);
        $this->assertContains('REAL_SOURCE_AUTHENTICITY_NOT_VERIFIED',$report['blockers']);
    }

    public function test_access_guard_and_real_or_url_references_rejected(): void
    {
        $f=$this->fixture();
        $this->actingAs($f['other'])->get(route('ccr.ai.evidence.index',$f['draft']))->assertForbidden();
        $this->post(route('ccr.ai.evidence.store',$f['draft']),$this->input())->assertForbidden();
        $this->actingAs($f['owner'])->post(route('ccr.ai.evidence.store',$f['draft']),array_merge($this->input(),['reference_code'=>'SOP-REAL-001']))->assertSessionHasErrors('reference_code');
        $this->post(route('ccr.ai.evidence.store',$f['draft']),array_merge($this->input(),['locator'=>'https://example.com']))->assertSessionHasErrors('locator');
        $this->assertDatabaseCount('ccr_ai_evidence_claims',0);
    }

    public function test_submitted_draft_cannot_gain_new_mappings(): void
    {
        $f=$this->fixture();
        DB::table('ccr_ai_assessment_drafts')->where('id',$f['draft'])->update(['status'=>'submitted']);
        $this->actingAs($f['owner'])->post(route('ccr.ai.evidence.store',$f['draft']),$this->input())->assertStatus(409);
        $this->assertDatabaseCount('ccr_ai_evidence_claims',0);
    }
}
