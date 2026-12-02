<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CcrAuthorizationPolicyDraftTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    private function fixture(): array
    {
        $admin=User::factory()->create(['is_active'=>true]); $admin->assignRole('super-admin');
        $owner=User::factory()->create(['is_active'=>true]); $owner->assignRole('global-ra');
        $other=User::factory()->create(['is_active'=>true]); $other->assignRole('local-ra');
        $now=now('UTC');
        $id=DB::table('change_control_records')->insertGetId([
            'ccr_number'=>'CCR-POLICY-'.uniqid(),'created_by'=>$owner->id,'title'=>'Synthetic policy test',
            'change_type'=>'materials','current_state'=>'A','proposed_state'=>'B','reason_for_change'=>'Test',
            'change_duration'=>'permanent','status'=>'draft','created_at'=>$now,'updated_at'=>$now,
        ]);
        return [$admin,$owner,$other,$id];
    }

    private function input(): array
    {
        return [
            'sop_identifier'=>'SOP-TEST-001','sop_revision'=>'Rev 1',
            'approval_authorities'=>'Draft authority matrix pending client quality signoff.',
            'independence_rules'=>'Reviewer must be independent of creator and action owner.',
            'required_evidence'=>'Controlled document revision verification is required.',
            'market_release_rules'=>'Each registered market requires separate release clearance.',
            'reassessment_triggers'=>'Changed material specification triggers renewed assessment.',
        ];
    }

    public function test_admin_saves_audited_draft_without_approval(): void
    {
        [$admin,$owner,,$id]=$this->fixture();
        $this->actingAs($admin)->post(route('ccr.authorization-policy.save',$id),$this->input())->assertRedirect();
        $this->assertDatabaseHas('ccr_authorization_policy_drafts',['change_control_record_id'=>$id,'status'=>'draft','revision'=>1]);
        $this->assertDatabaseHas('audit_logs',['entity_id'=>$id,'action'=>'ccr.authorization_policy.draft_saved']);
        $this->assertDatabaseHas('change_control_records',['id'=>$id,'status'=>'draft']);
        $this->actingAs($owner)->get(route('ccr.authorization-policy.show',$id))->assertOk()->assertSee('SOP-TEST-001');
    }

    public function test_same_data_is_idempotent_and_modified_data_increments_revision(): void
    {
        [$admin,,,$id]=$this->fixture();
        $this->actingAs($admin)->post(route('ccr.authorization-policy.save',$id),$this->input())->assertRedirect();
        $before=DB::table('audit_logs')->where('action','ccr.authorization_policy.draft_saved')->count();
        $this->actingAs($admin)->post(route('ccr.authorization-policy.save',$id),$this->input())->assertRedirect();
        $this->assertSame($before,DB::table('audit_logs')->where('action','ccr.authorization_policy.draft_saved')->count());
        $updated=$this->input(); $updated['sop_revision']='Rev 2';
        $this->actingAs($admin)->post(route('ccr.authorization-policy.save',$id),$updated)->assertRedirect();
        $this->assertDatabaseHas('ccr_authorization_policy_drafts',['change_control_record_id'=>$id,'revision'=>2,'sop_revision'=>'Rev 2']);
    }

    public function test_owner_and_unrelated_accounts_cannot_modify_draft(): void
    {
        [$admin,$owner,$other,$id]=$this->fixture();
        $this->actingAs($owner)->post(route('ccr.authorization-policy.save',$id),$this->input())->assertForbidden();
        $this->actingAs($other)->get(route('ccr.authorization-policy.show',$id))->assertForbidden();
        $this->actingAs($other)->post(route('ccr.authorization-policy.save',$id),$this->input())->assertForbidden();
        $this->assertDatabaseCount('ccr_authorization_policy_drafts',0);
    }

    public function test_validation_and_locked_ccr_prevent_writes(): void
    {
        [$admin,,,$id]=$this->fixture();
        $bad=$this->input(); $bad['independence_rules']='short';
        $this->actingAs($admin)->post(route('ccr.authorization-policy.save',$id),$bad)->assertSessionHasErrors('independence_rules');
        DB::table('change_control_records')->where('id',$id)->update(['status'=>'submitted']);
        $this->actingAs($admin)->post(route('ccr.authorization-policy.save',$id),$this->input())->assertStatus(409);
        $this->assertDatabaseCount('ccr_authorization_policy_drafts',0);
    }
}
