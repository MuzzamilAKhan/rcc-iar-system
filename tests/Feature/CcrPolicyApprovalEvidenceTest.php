<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CcrPolicyApprovalEvidenceTest extends TestCase
{
    use RefreshDatabase;
    protected function setUp(): void { parent::setUp(); $this->seed(RolesAndPermissionsSeeder::class); }

    private function fixture(): array
    {
        $admin=User::factory()->create(['is_active'=>true]);$admin->assignRole('super-admin');
        $creator=User::factory()->create(['is_active'=>true]);$creator->assignRole('global-ra');
        $qa=User::factory()->create(['is_active'=>true]);$qa->assignRole('qa-reviewer');
        $other=User::factory()->create(['is_active'=>true]);$other->assignRole('qa-reviewer');
        $now=now('UTC');
        $id=DB::table('change_control_records')->insertGetId([
            'ccr_number'=>'CCR-EVID-'.uniqid(),'created_by'=>$creator->id,'title'=>'Synthetic source approval',
            'change_type'=>'materials','current_state'=>'A','proposed_state'=>'B','reason_for_change'=>'Test',
            'change_duration'=>'permanent','status'=>'draft','created_at'=>$now,'updated_at'=>$now,
        ]);
        DB::table('ccr_authorization_policy_drafts')->insert([
            'change_control_record_id'=>$id,'status'=>'reviewed','revision'=>2,'sop_identifier'=>'SOP-TEST',
            'sop_revision'=>'Rev A','approval_authorities'=>'Draft requirements only, no approval.',
            'independence_rules'=>'Independence required to verify company policy.',
            'required_evidence'=>'Relevant controlled approval records are required.',
            'market_release_rules'=>'Every market release decision must be separate.',
            'reassessment_triggers'=>'Material updates require full reassessment.',
            'drafted_by_user_id'=>$admin->id,'reviewer_user_id'=>$qa->id,'submitted_by_user_id'=>$admin->id,
            'submitted_revision'=>2,'submitted_at'=>$now,'reviewed_by_user_id'=>$qa->id,
            'reviewed_at'=>$now,'reviewed_revision'=>2,'review_comment'=>'Technically reviewed, not approved.',
            'created_at'=>$now,'updated_at'=>$now,
        ]);
        return [$admin,$creator,$qa,$other,$id];
    }

    private function fields(): array
    {
        return ['approved_sop_reference'=>'SOP-TEST','approved_sop_revision'=>'Rev A',
            'approval_record_reference'=>'TEST-APPROVAL-001','approval_authority'=>'Test Quality Authority',
            'source_approval_date'=>'2026-01-10',
            'evidence_scope_and_limitations'=>'Synthetic reference for UAT only; independently verify the real approved controlled source.'];
    }

    public function test_admin_creates_revisioned_draft_idempotently_without_authorization(): void
    {
        [$admin,,,$other,$id]=$this->fixture();
        $this->actingAs($admin)->post(route('ccr.policy-evidence.save',$id),$this->fields())->assertRedirect();
        $count=DB::table('audit_logs')->where('action','ccr.policy_evidence.draft_saved')->count();
        $this->actingAs($admin)->post(route('ccr.policy-evidence.save',$id),$this->fields())->assertRedirect();
        $this->assertSame($count,DB::table('audit_logs')->where('action','ccr.policy_evidence.draft_saved')->count());
        $changed=$this->fields();$changed['approval_record_reference']='TEST-APPROVAL-002';
        $this->actingAs($admin)->post(route('ccr.policy-evidence.save',$id),$changed)->assertRedirect();
        $this->assertDatabaseHas('ccr_policy_approval_evidence',['change_control_record_id'=>$id,'status'=>'draft','revision'=>2,'policy_revision_snapshot'=>2]);
        $this->assertDatabaseHas('change_control_records',['id'=>$id,'status'=>'draft']);
    }

    public function test_independent_source_verification_is_not_company_approval(): void
    {
        [$admin,,$qa,$other,$id]=$this->fixture();
        $this->actingAs($admin)->post(route('ccr.policy-evidence.save',$id),$this->fields())->assertRedirect();
        $this->actingAs($admin)->post(route('ccr.policy-evidence.submit',$id))->assertRedirect();
        $this->actingAs($other)->get(route('ccr.policy-evidence.show',$id))->assertForbidden();
        $this->actingAs($admin)->post(route('ccr.policy-evidence.save',$id),$this->fields())->assertStatus(409);
        $this->actingAs($qa)->post(route('ccr.policy-evidence.decide',$id),['decision'=>'verified','verification_comment'=>'Source was checked against controlled approval register.'])->assertStatus(422);
        $this->actingAs($qa)->post(route('ccr.policy-evidence.decide',$id),['decision'=>'verified','source_checked'=>'1','verification_comment'=>'Source independently checked; genuine signatories verified separately.'])->assertRedirect();
        $this->assertDatabaseHas('ccr_policy_approval_evidence',['change_control_record_id'=>$id,'status'=>'verified','verified_revision'=>1]);
        $this->assertDatabaseHas('change_control_records',['id'=>$id,'status'=>'draft']);
        $this->actingAs($qa)->post(route('ccr.policy-evidence.decide',$id),['decision'=>'verified','source_checked'=>'1','verification_comment'=>'Repeated verification should not succeed.'])->assertStatus(409);
    }

    public function test_return_correction_resubmit_and_revision_checks(): void
    {
        [$admin,,$qa,,$id]=$this->fixture();
        $this->actingAs($admin)->post(route('ccr.policy-evidence.save',$id),$this->fields())->assertRedirect();
        $this->actingAs($admin)->post(route('ccr.policy-evidence.submit',$id))->assertRedirect();
        $this->actingAs($qa)->post(route('ccr.policy-evidence.decide',$id),['decision'=>'returned','verification_comment'=>'Approval authority could not be verified against company matrix.'])->assertRedirect();
        $changed=$this->fields();$changed['approval_authority']='Corrected Quality Signatory';
        $this->actingAs($admin)->post(route('ccr.policy-evidence.save',$id),$changed)->assertRedirect();
        $this->assertDatabaseHas('ccr_policy_approval_evidence',['change_control_record_id'=>$id,'status'=>'draft','revision'=>2]);
        $this->actingAs($admin)->post(route('ccr.policy-evidence.submit',$id))->assertRedirect();
        $this->actingAs($qa)->post(route('ccr.policy-evidence.decide',$id),['decision'=>'verified','source_checked'=>'1','verification_comment'=>'Corrected record was independently verified.'])->assertRedirect();
        $this->assertDatabaseHas('ccr_policy_approval_evidence',['change_control_record_id'=>$id,'status'=>'verified','verified_revision'=>2]);
    }

    public function test_draft_requires_current_review_matching_sop_and_locked_ccr_rejects(): void
    {
        [$admin,$creator,$qa,,$id]=$this->fixture();
        $bad=$this->fields();$bad['approved_sop_revision']='Rev Z';
        $this->actingAs($admin)->post(route('ccr.policy-evidence.save',$id),$bad)->assertStatus(422);
        $this->actingAs($creator)->post(route('ccr.policy-evidence.save',$id),$this->fields())->assertForbidden();
        DB::table('ccr_authorization_policy_drafts')->where('change_control_record_id',$id)->update(['status'=>'returned']);
        $this->actingAs($admin)->post(route('ccr.policy-evidence.save',$id),$this->fields())->assertStatus(409);
        DB::table('ccr_authorization_policy_drafts')->where('change_control_record_id',$id)->update(['status'=>'reviewed']);
        DB::table('change_control_records')->where('id',$id)->update(['status'=>'submitted']);
        $this->actingAs($admin)->post(route('ccr.policy-evidence.save',$id),$this->fields())->assertStatus(409);
        $this->assertDatabaseCount('ccr_policy_approval_evidence',0);
    }
}
