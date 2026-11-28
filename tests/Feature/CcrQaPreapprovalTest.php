<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CcrQaPreapprovalTest extends TestCase
{
    use RefreshDatabase;
    protected function setUp(): void { parent::setUp(); $this->seed(RolesAndPermissionsSeeder::class); }
    private function fixture(): array
    {
        $owner=User::factory()->create(['is_active'=>true]);$owner->assignRole('global-ra');
        $admin=User::factory()->create(['is_active'=>true]);$admin->assignRole('super-admin');
        $qa=User::factory()->create(['is_active'=>true]);$qa->assignRole('qa-reviewer');
        $outsider=User::factory()->create(['is_active'=>true]);$outsider->assignRole('local-ra');
        $now=now('UTC');
        $id=DB::table('change_control_records')->insertGetId([
            'ccr_number'=>'CCR-QA-'.uniqid(),'created_by'=>$owner->id,'title'=>'Synthetic QA control',
            'change_type'=>'materials','current_state'=>'A','proposed_state'=>'B','reason_for_change'=>'Test',
            'change_duration'=>'permanent','status'=>'draft','created_at'=>$now,'updated_at'=>$now,
        ]);
        return [$owner,$admin,$qa,$outsider,$id];
    }
    private function assign(User $admin, User $qa, int $id): void
    {
        $this->actingAs($admin)->post(route('ccr.qa.assign',$id),['reviewer_user_id'=>$qa->id])->assertRedirect();
    }
    public function test_super_admin_assigns_real_qa_role_once_and_queue_is_scoped(): void
    {
        [$owner,$admin,$qa,$outsider,$id]=$this->fixture();
        $this->actingAs($outsider)->get(route('ccr.qa.show',$id))->assertForbidden();
        $this->actingAs($owner)->post(route('ccr.qa.assign',$id),['reviewer_user_id'=>$qa->id])->assertForbidden();
        $this->actingAs($admin)->post(route('ccr.qa.assign',$id),['reviewer_user_id'=>$outsider->id])->assertStatus(422);
        $this->assign($admin,$qa,$id);
        $this->actingAs($qa)->get(route('ccr.qa.queue'))->assertOk()->assertSee('Synthetic QA control');
        $this->actingAs($outsider)->get(route('ccr.qa.queue'))->assertForbidden();
        $this->actingAs($admin)->post(route('ccr.qa.assign',$id),['reviewer_user_id'=>$qa->id])->assertStatus(409);
        $this->assertDatabaseHas('ccr_qa_preapprovals',['change_control_record_id'=>$id,'status'=>'assigned']);
    }
    public function test_unresolved_readiness_blocks_submission_and_never_grants_qa_approval(): void
    {
        [$owner,$admin,$qa,, $id]=$this->fixture();
        $this->assign($admin,$qa,$id);
        $this->actingAs($owner)->post(route('ccr.qa.submit',$id))->assertStatus(409);
        $this->actingAs($qa)->post(route('ccr.qa.decide',$id),[
            'decision'=>'preapproved','decision_comment'=>'Cannot approve incomplete assessment',
        ])->assertStatus(409);
        $this->assertDatabaseHas('ccr_qa_preapprovals',['change_control_record_id'=>$id,'status'=>'assigned']);
        $this->assertDatabaseHas('change_control_records',['id'=>$id,'status'=>'draft']);
    }
    public function test_qa_cannot_self_review_or_assign_ccr_owner(): void
    {
        [$owner,$admin,$qa,, $id]=$this->fixture();
        $owner->assignRole('qa-reviewer');
        $this->actingAs($admin)->post(route('ccr.qa.assign',$id),['reviewer_user_id'=>$owner->id])->assertStatus(409);
        $this->assign($admin,$qa,$id);
        $this->actingAs($admin)->post(route('ccr.qa.decide',$id),[
            'decision'=>'returned','decision_comment'=>'Please correct identified issues',
        ])->assertStatus(409);
        $this->actingAs($qa)->post(route('ccr.qa.submit',$id))->assertForbidden();
    }
    public function test_snapshot_changes_on_source_evidence_edit_without_writing_approval(): void
    {
        [$owner,,,,$id]=$this->fixture();
        $snapshot=app(\App\Services\Ccr\CcrQaSnapshot::class);
        $before=$snapshot->hash($id);
        DB::table('change_control_records')->where('id',$id)->update(['reason_for_change'=>'Revised rationale']);
        $this->assertNotSame($before,$snapshot->hash($id));
        $this->assertDatabaseCount('ccr_qa_preapprovals',0);
    }
}
