<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Ccr\CcrCrbReadiness;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CcrCrbGovernanceTest extends TestCase
{
    use RefreshDatabase;
    protected function setUp(): void { parent::setUp(); $this->seed(RolesAndPermissionsSeeder::class); }
    private function fixture(): array
    {
        $owner=User::factory()->create(['is_active'=>true]);$owner->assignRole('global-ra');
        $admin=User::factory()->create(['is_active'=>true]);$admin->assignRole('super-admin');
        $qa=User::factory()->create(['is_active'=>true]);$qa->assignRole('qa-reviewer');
        $member=User::factory()->create(['is_active'=>true]);$member->assignRole('crb-member');
        $other=User::factory()->create(['is_active'=>true]);$other->assignRole('local-ra');
        $now=now('UTC');
        $id=DB::table('change_control_records')->insertGetId([
            'ccr_number'=>'CCR-CRB-'.uniqid(),'created_by'=>$owner->id,'title'=>'Synthetic CRB governance',
            'change_type'=>'materials','current_state'=>'A','proposed_state'=>'B','reason_for_change'=>'Test',
            'change_duration'=>'permanent','status'=>'draft','created_at'=>$now,'updated_at'=>$now,
        ]);
        return [$owner,$admin,$qa,$member,$other,$id];
    }
    public function test_only_admin_can_configure_valid_immutable_quorum_and_audit(): void
    {
        [$owner,$admin,,,, $id]=$this->fixture();
        $this->actingAs($owner)->post(route('ccr.crb.configure',$id),['required_quorum'=>2])->assertForbidden();
        $this->actingAs($admin)->post(route('ccr.crb.configure',$id),['required_quorum'=>1])->assertSessionHasErrors();
        $this->actingAs($admin)->post(route('ccr.crb.configure',$id),['required_quorum'=>2])->assertRedirect();
        $this->actingAs($admin)->post(route('ccr.crb.configure',$id),['required_quorum'=>3])->assertStatus(409);
        $this->assertDatabaseHas('ccr_crb_boards',['change_control_record_id'=>$id,'required_quorum'=>2,'status'=>'configuring']);
        $this->assertDatabaseHas('audit_logs',['entity_id'=>$id,'action'=>'ccr.crb.board_configured']);
    }
    public function test_members_must_have_role_be_independent_and_cannot_be_duplicated(): void
    {
        [$owner,$admin,$qa,$member,$other,$id]=$this->fixture();
        $this->actingAs($admin)->post(route('ccr.crb.configure',$id),['required_quorum'=>2])->assertRedirect();
        $this->actingAs($admin)->post(route('ccr.crb.appoint',$id),['user_id'=>$owner->id])->assertStatus(422); // owner has no CRB role
        $this->actingAs($admin)->post(route('ccr.crb.appoint',$id),['user_id'=>$other->id])->assertStatus(422);
        $qa->assignRole('crb-member');
        $now=now('UTC');
        DB::table('ccr_qa_preapprovals')->insert(['change_control_record_id'=>$id,'reviewer_user_id'=>$qa->id,'assigned_by_user_id'=>$admin->id,'status'=>'assigned','created_at'=>$now,'updated_at'=>$now]);
        $this->actingAs($admin)->post(route('ccr.crb.appoint',$id),['user_id'=>$qa->id])->assertStatus(409);
        $this->actingAs($admin)->post(route('ccr.crb.appoint',$id),['user_id'=>$member->id])->assertRedirect();
        $this->actingAs($admin)->post(route('ccr.crb.appoint',$id),['user_id'=>$member->id])->assertStatus(409);
        $this->assertDatabaseCount('ccr_crb_members',1);
    }
    public function test_member_queue_scoped_and_viewer_roles_enforced(): void
    {
        [$owner,$admin,,$member,$other,$id]=$this->fixture();
        $this->actingAs($admin)->post(route('ccr.crb.configure',$id),['required_quorum'=>2])->assertRedirect();
        $this->actingAs($admin)->post(route('ccr.crb.appoint',$id),['user_id'=>$member->id])->assertRedirect();
        $this->actingAs($member)->get(route('ccr.crb.queue'))->assertOk()->assertSee('Synthetic CRB governance');
        $this->actingAs($member)->get(route('ccr.crb.show',$id))->assertOk()->assertSee('CRB readiness blockers');
        $this->actingAs($other)->get(route('ccr.crb.queue'))->assertForbidden();
        $this->actingAs($other)->get(route('ccr.crb.show',$id))->assertForbidden();
    }
    public function test_readiness_never_authorizes_crb_vote_or_changes_ccr(): void
    {
        [$owner,$admin,,$member,,$id]=$this->fixture();
        $this->actingAs($admin)->post(route('ccr.crb.configure',$id),['required_quorum'=>2])->assertRedirect();
        $this->actingAs($admin)->post(route('ccr.crb.appoint',$id),['user_id'=>$member->id])->assertRedirect();
        $before=DB::table('audit_logs')->count();
        $result=app(CcrCrbReadiness::class)->inspect($id);
        $this->assertFalse($result['candidate_complete']);
        $this->assertTrue(count($result['issues'])>=2);
        $this->actingAs($owner)->get(route('ccr.crb.show',$id))->assertOk();
        $this->assertSame($before,DB::table('audit_logs')->count());
        $this->assertDatabaseHas('change_control_records',['id'=>$id,'status'=>'draft']);
        $this->assertDatabaseHas('ccr_crb_boards',['change_control_record_id'=>$id,'status'=>'configuring']);
    }
}
