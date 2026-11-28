<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class CcrImplementationPlanTest extends TestCase
{
    use RefreshDatabase;
    protected function setUp(): void { parent::setUp(); $this->seed(RolesAndPermissionsSeeder::class); }

    private function fixture(): array
    {
        $creator = User::factory()->create(['is_active'=>true]); $creator->assignRole('global-ra');
        $owner = User::factory()->create(['is_active'=>true]); $owner->assignRole('local-ra');
        $outsider = User::factory()->create(['is_active'=>true]); $outsider->assignRole('local-ra');
        $admin = User::factory()->create(['is_active'=>true]); $admin->assignRole('super-admin');
        $p = Product::create(['sap_code'=>'SYNTH-PLAN-'.uniqid(), 'product_name'=>'Synthetic planning device']);
        $now = now('UTC');
        $ccr = DB::table('change_control_records')->insertGetId([
            'ccr_number'=>'CCR-PLAN-'.uniqid(), 'created_by'=>$creator->id,
            'title'=>'Synthetic supplier planning', 'change_type'=>'materials',
            'current_state'=>'A','proposed_state'=>'B','reason_for_change'=>'Synthetic test',
            'change_duration'=>'permanent','status'=>'draft', 'created_at'=>$now,'updated_at'=>$now,
        ]);
        DB::table('ccr_products')->insert(['change_control_record_id'=>$ccr,'product_id'=>$p->id,'created_at'=>$now,'updated_at'=>$now]);
        $action = DB::table('ccr_actions')->insertGetId([
            'change_control_record_id'=>$ccr,'title'=>'Verify material equivalence',
            'description'=>'Prepare evidence for future implementation planning.',
            'owner_user_id'=>$owner->id, 'created_by_user_id'=>$creator->id,
            'due_date'=>now()->addDays(10)->toDateString(), 'status'=>'proposed',
            'created_at'=>$now,'updated_at'=>$now,
        ]);
        return [$creator,$owner,$outsider,$admin,$ccr,$action];
    }
    private function payload(): array
    {
        return [
            'implementation_steps'=>'Draft steps to obtain supplier qualification and verify the material specifications.',
            'verification_criteria'=>'Review approved specifications and evidence before any implementation decision.',
            'rollback_plan'=>'If qualification fails, maintain the currently qualified supplier and stop the proposed change.',
            'dependency_notes'=>'Dependent evidence and supplier review must be resolved before execution.',
            'market_restrictions'=>'Hold every impacted market pending independent RA assessment and authorization.',
            'proposed_start_date'=>'2026-12-05', 'target_end_date'=>'2026-12-15',
        ];
    }
    public function test_owner_can_save_audited_draft_without_authorizing_execution(): void
    {
        Mail::fake(); [$creator,$owner,,,$ccr,$action]=$this->fixture();
        $this->actingAs($owner)->get(route('ccr.implementation-plan.show',$action))->assertOk()->assertSee('Planning only');
        $this->actingAs($owner)->post(route('ccr.implementation-plan.save',$action),$this->payload())->assertRedirect();
        $this->assertDatabaseHas('ccr_action_implementation_plans',['action_id'=>$action,'status'=>'draft','revision'=>1]);
        $this->assertDatabaseHas('ccr_actions',['id'=>$action,'status'=>'proposed']);
        $this->assertDatabaseHas('change_control_records',['id'=>$ccr,'status'=>'draft']);
        $this->assertDatabaseHas('audit_logs',['entity_id'=>$ccr,'action'=>'ccr.implementation.plan.draft_saved']);
        Mail::assertNothingOutgoing();
    }
    public function test_idempotent_save_and_changed_plan_increments_revision(): void
    {
        [,$owner,,,,$action]=$this->fixture();
        $this->actingAs($owner)->post(route('ccr.implementation-plan.save',$action),$this->payload())->assertRedirect();
        $this->actingAs($owner)->post(route('ccr.implementation-plan.save',$action),$this->payload())->assertRedirect();
        $this->assertSame(1,(int)DB::table('ccr_action_implementation_plans')->where('action_id',$action)->value('revision'));
        $data=$this->payload();$data['dependency_notes']='Additional documented qualification must be complete first.';
        $this->actingAs($owner)->post(route('ccr.implementation-plan.save',$action),$data)->assertRedirect();
        $this->assertSame(2,(int)DB::table('ccr_action_implementation_plans')->where('action_id',$action)->value('revision'));
        $this->assertSame(2,DB::table('audit_logs')->where('action','ccr.implementation.plan.draft_saved')->count());
    }
    public function test_outsiders_and_admin_cannot_save_owner_plan(): void
    {
        [$creator,$owner,$outsider,$admin,,$action]=$this->fixture();
        $this->actingAs($outsider)->get(route('ccr.implementation-plan.show',$action))->assertForbidden();
        $this->actingAs($outsider)->post(route('ccr.implementation-plan.save',$action),$this->payload())->assertForbidden();
        $this->actingAs($admin)->get(route('ccr.implementation-plan.show',$action))->assertOk();
        $this->actingAs($admin)->post(route('ccr.implementation-plan.save',$action),$this->payload())->assertForbidden();
        $this->actingAs($creator)->get(route('ccr.implementation-plan.show',$action))->assertOk();
        $this->assertDatabaseCount('ccr_action_implementation_plans',0);
    }
    public function test_validation_and_locked_states_prevent_writes(): void
    {
        [,$owner,,,$ccr,$action]=$this->fixture();
        $bad=$this->payload();$bad['rollback_plan']='too short';
        $this->actingAs($owner)->post(route('ccr.implementation-plan.save',$action),$bad)->assertSessionHasErrors('rollback_plan');
        $this->assertDatabaseCount('ccr_action_implementation_plans',0);
        DB::table('change_control_records')->where('id',$ccr)->update(['status'=>'pending_approval']);
        $this->actingAs($owner)->post(route('ccr.implementation-plan.save',$action),$this->payload())->assertStatus(409);
        $this->assertDatabaseCount('ccr_action_implementation_plans',0);
    }
}
