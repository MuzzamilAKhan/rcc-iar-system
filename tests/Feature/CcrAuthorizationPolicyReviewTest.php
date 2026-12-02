<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CcrAuthorizationPolicyReviewTest extends TestCase
{
    use RefreshDatabase;
    protected function setUp(): void { parent::setUp(); $this->seed(RolesAndPermissionsSeeder::class); }

    private function fixture(): array
    {
        $admin=User::factory()->create(['is_active'=>true]); $admin->assignRole('super-admin');
        $owner=User::factory()->create(['is_active'=>true]); $owner->assignRole('global-ra');
        $reviewer=User::factory()->create(['is_active'=>true]); $reviewer->assignRole('qa-reviewer');
        $other=User::factory()->create(['is_active'=>true]); $other->assignRole('qa-reviewer');
        $now=now('UTC');
        $id=DB::table('change_control_records')->insertGetId([
            'ccr_number'=>'CCR-POLREV-'.uniqid(),'created_by'=>$owner->id,'title'=>'Synthetic review',
            'change_type'=>'materials','current_state'=>'A','proposed_state'=>'B','reason_for_change'=>'Test',
            'change_duration'=>'permanent','status'=>'draft','created_at'=>$now,'updated_at'=>$now,
        ]);
        DB::table('ccr_authorization_policy_drafts')->insert([
            'change_control_record_id'=>$id,'status'=>'draft','revision'=>2,'sop_identifier'=>'SOP-TEST',
            'sop_revision'=>'Rev A','approval_authorities'=>'Detailed authority matrix draft for testing.',
            'independence_rules'=>'Independent reviewer required for policy review.',
            'required_evidence'=>'Controlled evidence and revision records required.',
            'market_release_rules'=>'Market-specific release remains separately blocked.',
            'reassessment_triggers'=>'Material changes trigger reassessment.',
            'drafted_by_user_id'=>$admin->id,'created_at'=>$now,'updated_at'=>$now,
        ]);
        return [$admin,$owner,$reviewer,$other,$id];
    }

    private function submit(User $admin,User $reviewer,int $id): void
    {
        $this->actingAs($admin)->post(route('ccr.authorization-policy.review.submit',$id),['reviewer_user_id'=>$reviewer->id])->assertRedirect();
    }

    public function test_submit_locks_edits_and_scopes_reviewer_queue(): void
    {
        [$admin,,$reviewer,$other,$id]=$this->fixture(); $this->submit($admin,$reviewer,$id);
        $this->assertDatabaseHas('ccr_authorization_policy_drafts',['change_control_record_id'=>$id,'status'=>'submitted','submitted_revision'=>2]);
        $this->actingAs($reviewer)->get(route('ccr.authorization-policy.review.queue'))->assertOk()->assertSee('Synthetic review');
        $this->actingAs($other)->get(route('ccr.authorization-policy.review.show',$id))->assertForbidden();
        $this->actingAs($admin)->post(route('ccr.authorization-policy.save',$id),[])->assertStatus(409);
        $this->assertDatabaseHas('change_control_records',['id'=>$id,'status'=>'draft']);
    }

    public function test_independent_review_is_not_approval(): void
    {
        [$admin,,$reviewer,$other,$id]=$this->fixture(); $this->submit($admin,$reviewer,$id);
        $this->actingAs($other)->post(route('ccr.authorization-policy.review.decide',$id),['decision'=>'reviewed','review_comment'=>'This draft is technically complete.'])->assertForbidden();
        $this->actingAs($reviewer)->post(route('ccr.authorization-policy.review.decide',$id),['decision'=>'reviewed','review_comment'=>'Technically reviewed with source checks pending formal company approval.'])->assertRedirect();
        $this->assertDatabaseHas('ccr_authorization_policy_drafts',['change_control_record_id'=>$id,'status'=>'reviewed','reviewed_revision'=>2]);
        $this->actingAs($reviewer)->post(route('ccr.authorization-policy.review.decide',$id),['decision'=>'reviewed','review_comment'=>'Another review attempt.'])->assertStatus(409);
        $this->assertDatabaseHas('change_control_records',['id'=>$id,'status'=>'draft']);
    }

    public function test_return_and_resubmission_and_identity_controls(): void
    {
        [$admin,$owner,$reviewer,$other,$id]=$this->fixture();
        $this->actingAs($admin)->post(route('ccr.authorization-policy.review.submit',$id),['reviewer_user_id'=>$owner->id])->assertStatus(422);
        $this->submit($admin,$reviewer,$id);
        $this->actingAs($reviewer)->post(route('ccr.authorization-policy.review.decide',$id),['decision'=>'returned','review_comment'=>'Specify verified signing authority for each stage.'])->assertRedirect();
        $this->assertDatabaseHas('ccr_authorization_policy_drafts',['change_control_record_id'=>$id,'status'=>'returned']);
        $this->actingAs($admin)->post(route('ccr.authorization-policy.review.submit',$id),['reviewer_user_id'=>$other->id])->assertStatus(409);
        $this->submit($admin,$reviewer,$id);
        $this->assertDatabaseHas('ccr_authorization_policy_drafts',['change_control_record_id'=>$id,'status'=>'submitted']);
    }

    public function test_inactive_reviewer_and_locked_ccr_rejected(): void
    {
        [$admin,,$reviewer,,$id]=$this->fixture(); $reviewer->update(['is_active'=>false]);
        $this->actingAs($admin)->post(route('ccr.authorization-policy.review.submit',$id),['reviewer_user_id'=>$reviewer->id])->assertStatus(422);
        DB::table('change_control_records')->where('id',$id)->update(['status'=>'submitted']);
        $this->actingAs($admin)->post(route('ccr.authorization-policy.review.submit',$id),['reviewer_user_id'=>$reviewer->id])->assertStatus(409);
    }
}
