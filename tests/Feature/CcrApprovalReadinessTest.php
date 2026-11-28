<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Ccr\CcrApprovalReadiness;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CcrApprovalReadinessTest extends TestCase
{
    use RefreshDatabase;
    protected function setUp(): void { parent::setUp(); $this->seed(RolesAndPermissionsSeeder::class); }
    private function fixture(): array
    {
        $owner=User::factory()->create(['is_active'=>true]);$owner->assignRole('global-ra');
        $admin=User::factory()->create(['is_active'=>true]);$admin->assignRole('super-admin');
        $outsider=User::factory()->create(['is_active'=>true]);$outsider->assignRole('local-ra');
        $now=now('UTC');
        $id=DB::table('change_control_records')->insertGetId([
            'ccr_number'=>'CCR-READ-'.uniqid(), 'created_by'=>$owner->id,
            'title'=>'Synthetic supplier change', 'change_type'=>'materials', 'current_state'=>'A',
            'proposed_state'=>'B','reason_for_change'=>'Test only','change_duration'=>'permanent',
            'status'=>'draft','created_at'=>$now,'updated_at'=>$now,
        ]);
        return [$owner,$admin,$outsider,$id];
    }
    public function test_readiness_is_owner_or_admin_only_and_read_only(): void
    {
        [$owner,$admin,$outsider,$id]=$this->fixture();
        $before=DB::table('audit_logs')->count();
        $this->actingAs($outsider)->get(route('ccr.approval-readiness.show',$id))->assertForbidden();
        $this->actingAs($owner)->get(route('ccr.approval-readiness.show',$id))->assertOk()->assertSee('Preliminary CCR approval-readiness');
        $this->actingAs($admin)->get(route('ccr.approval-readiness.show',$id))->assertOk();
        $this->assertSame($before,DB::table('audit_logs')->count());
        $this->assertDatabaseHas('change_control_records',['id'=>$id,'status'=>'draft']);
    }
    public function test_missing_impact_market_and_action_are_blockers(): void
    {
        [,,,$id]=$this->fixture();
        $report=app(CcrApprovalReadiness::class)->inspect($id);
        $this->assertGreaterThan(16,$report['blocker_count']);
        $all=implode(' ',array_merge(...array_map(fn($v)=>$v['issues'],$report['sections'])));
        $this->assertStringContainsString('No mandatory country regulatory screening', $all);
        $this->assertStringContainsString('No proposed actions documented', $all);
        $this->assertStringContainsString('Impact decision missing', $all);
    }
    public function test_selected_area_without_review_and_potential_document_block(): void
    {
        [$owner,,,$id]=$this->fixture();$now=now('UTC');
        DB::table('ccr_impact_decisions')->insert([
            'change_control_record_id'=>$id,'area_code'=>'materials','decision'=>'selected',
            'suggested_by_rule'=>true,'decided_by'=>$owner->id,'created_at'=>$now,'updated_at'=>$now,
        ]);
        DB::table('ccr_document_impacts')->insert([
            'change_control_record_id'=>$id,'document_identifier'=>'TEST-SPEC','document_revision'=>'Rev A',
            'document_title'=>'Synthetic specification','status'=>'potential','impact_rationale'=>'Material change',
            'created_by_user_id'=>$owner->id,'created_at'=>$now,'updated_at'=>$now,
        ]);
        $report=app(CcrApprovalReadiness::class)->inspect($id);
        $all=implode(' ',array_merge(...array_map(fn($v)=>$v['issues'],$report['sections'])));
        $this->assertStringContainsString('SME not assigned: Materials', $all);
        $this->assertStringContainsString('Document impact not resolved: TEST-SPEC', $all);
    }
    public function test_no_implicit_approval_or_database_writes(): void
    {
        [$owner,,,$id]=$this->fixture();
        $before=DB::table('change_control_records')->find($id);
        $report=app(CcrApprovalReadiness::class)->inspect($id);
        $this->assertGreaterThan(0,$report['blocker_count']);
        $this->assertSame($before->status,DB::table('change_control_records')->find($id)->status);
        $this->assertDatabaseCount('ccr_action_evidence_reviews',0);
        $this->assertDatabaseCount('audit_logs',0);
    }
}
