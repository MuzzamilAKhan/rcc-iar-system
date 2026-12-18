<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CcrAiAssessmentSandboxTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        config(['ccr_ai.mode'=>'simulated','ccr_ai.external_enabled'=>false]);
    }

    private function fixture(): array
    {
        $owner=User::factory()->create(['is_active'=>true]); $owner->assignRole('global-ra');
        $sme=User::factory()->create(['is_active'=>true]); $sme->assignRole('local-ra');
        $other=User::factory()->create(['is_active'=>true]); $other->assignRole('local-ra');
        $admin=User::factory()->create(['is_active'=>true]); $admin->assignRole('super-admin');
        $now=now('UTC');
        $ccr=DB::table('change_control_records')->insertGetId([
            'ccr_number'=>'CCR-AI-'.uniqid(),'created_by'=>$owner->id,
            'title'=>'Synthetic simulation assessment','change_type'=>'materials',
            'current_state'=>'Fictional material A','proposed_state'=>'Fictional material B',
            'reason_for_change'=>'Synthetic-only evaluation','change_duration'=>'permanent',
            'status'=>'draft','created_at'=>$now,'updated_at'=>$now,
        ]);
        DB::table('ccr_impact_decisions')->insert([
            'change_control_record_id'=>$ccr,'area_code'=>'materials','decision'=>'selected',
            'suggested_by_rule'=>false,'decided_by'=>$owner->id,'created_at'=>$now,'updated_at'=>$now,
        ]);
        $assignment=DB::table('ccr_sme_assignments')->insertGetId([
            'change_control_record_id'=>$ccr,'area_code'=>'materials','assigned_to_user_id'=>$sme->id,
            'assigned_by_user_id'=>$owner->id,'status'=>'assigned','assigned_at'=>$now,
            'created_at'=>$now,'updated_at'=>$now,
        ]);
        return compact('owner','sme','other','admin','ccr','assignment');
    }

    private function generated(array $f): int
    {
        $this->actingAs($f['sme'])->post(route('ccr.ai.generate',$f['assignment']),['synthetic_acknowledged'=>'1'])
            ->assertRedirect();
        return (int)DB::table('ccr_ai_assessment_drafts')->value('id');
    }

    private function human(): array
    {
        return [
            'human_answer'=>'uncertain','human_conclusion'=>'further_assessment',
            'human_rationale'=>'A synthetic assessment needs independent examination of possible material and process changes.',
            'human_actions'=>'Evaluate fictional test evidence and request independent review.',
            'human_notes'=>'No controlled sources or verified citations were used; this is a local evaluation only.',
        ];
    }

    public function test_sme_can_generate_synthetic_draft_without_touching_real_assessment_or_external_provider(): void
    {
        Http::fake();
        $f=$this->fixture();
        $this->actingAs($f['sme'])->get(route('ccr.ai.index',$f['assignment']))->assertOk()
            ->assertSee('Synthetic AI assessment draft sandbox');
        $id=$this->generated($f);
        $this->assertDatabaseHas('ccr_ai_assessment_drafts',[
            'id'=>$id,'mode'=>'simulated','status'=>'draft','suggested_answer'=>'uncertain',
            'evidence_state'=>'NO_VERIFIED_CITATIONS',
        ]);
        $this->assertDatabaseCount('ccr_sme_responses',0);
        $this->assertDatabaseHas('ccr_sme_assignments',['id'=>$f['assignment'],'status'=>'assigned']);
        $this->actingAs($f['sme'])->get(route('ccr.ai.show',$id))->assertOk()
            ->assertSee('NO_VERIFIED_CITATIONS')->assertSee('Generated rationale');
        Http::assertNothingSent();
        $log=DB::table('audit_logs')->where('action','ccr.ai.synthetic_draft_created')->first();
        $this->assertNotNull($log);
        $this->assertStringNotContainsString('hypothetical',strtolower((string)$log->new_values));
    }

    public function test_human_edit_and_independent_review_do_not_authorize_or_modify_sme(): void
    {
        $f=$this->fixture(); $id=$this->generated($f);
        $this->actingAs($f['sme'])->post(route('ccr.ai.submit',$id))->assertStatus(422);
        $this->post(route('ccr.ai.revise',$id),$this->human())->assertRedirect();
        $this->assertDatabaseHas('ccr_ai_assessment_drafts',['id'=>$id,'suggested_answer'=>'uncertain',
            'human_answer'=>'uncertain','status'=>'draft']);
        $this->post(route('ccr.ai.submit',$id))->assertRedirect();
        $this->assertDatabaseHas('ccr_ai_assessment_drafts',['id'=>$id,'status'=>'submitted']);
        $this->post(route('ccr.ai.revise',$id),$this->human())->assertStatus(409);
        $this->actingAs($f['admin'])->get(route('ccr.ai.queue'))->assertOk();
        $this->get(route('ccr.ai.show',$id))->assertOk()->assertSee('Human draft');
        $this->post(route('ccr.ai.decide',$id),['decision'=>'reviewed',
            'review_reason'=>'Synthetic draft metadata examined independently; not a clinical or regulatory approval.'])->assertRedirect();
        $this->assertDatabaseHas('ccr_ai_assessment_drafts',['id'=>$id,'status'=>'reviewed',
            'reviewed_by_user_id'=>$f['admin']->id]);
        $this->post(route('ccr.ai.decide',$id),['decision'=>'returned',
            'review_reason'=>'Duplicate decisions are not allowed.'])->assertStatus(409);
        $this->assertDatabaseCount('ccr_sme_responses',0);
        $this->assertDatabaseHas('change_control_records',['id'=>$f['ccr'],'status'=>'draft']);
    }

    public function test_access_is_scoped_and_input_confirmation_is_required(): void
    {
        $f=$this->fixture();
        $this->actingAs($f['sme'])->post(route('ccr.ai.generate',$f['assignment']),[])
            ->assertSessionHasErrors('synthetic_acknowledged');
        $this->assertDatabaseCount('ccr_ai_assessment_drafts',0);
        $id=$this->generated($f);
        $this->actingAs($f['other'])->get(route('ccr.ai.index',$f['assignment']))->assertForbidden();
        $this->get(route('ccr.ai.show',$id))->assertForbidden();
        $this->post(route('ccr.ai.revise',$id),$this->human())->assertForbidden();
        $this->actingAs($f['owner'])->get(route('ccr.ai.queue'))->assertForbidden();
        $this->actingAs($f['admin'])->post(route('ccr.ai.generate',$f['assignment']),['synthetic_acknowledged'=>'1'])->assertForbidden();
        $this->assertDatabaseCount('ccr_ai_assessment_drafts',1);
    }

    public function test_locked_assignment_and_rate_limit_block_new_generations(): void
    {
        $f=$this->fixture();
        $this->actingAs($f['sme']);
        for($i=0;$i<5;$i++) {
            $this->post(route('ccr.ai.generate',$f['assignment']),['synthetic_acknowledged'=>'1'])->assertRedirect();
        }
        $this->post(route('ccr.ai.generate',$f['assignment']),['synthetic_acknowledged'=>'1'])->assertStatus(429);
        $this->assertDatabaseCount('ccr_ai_assessment_drafts',5);
        DB::table('ccr_sme_assignments')->where('id',$f['assignment'])->update(['status'=>'reviewed']);
        $this->post(route('ccr.ai.generate',$f['assignment']),['synthetic_acknowledged'=>'1'])->assertStatus(409);
    }

    public function test_external_mode_is_disabled_without_authorization_and_no_api_request_occurs(): void
    {
        Http::fake();
        $f=$this->fixture();
        config(['ccr_ai.mode'=>'openai_synthetic','ccr_ai.external_enabled'=>false,
            'ccr_ai.external_processing_authorized'=>false]);
        $this->actingAs($f['sme'])->post(route('ccr.ai.generate',$f['assignment']),['synthetic_acknowledged'=>'1'])
            ->assertSessionHasErrors('provider');
        $this->assertDatabaseCount('ccr_ai_assessment_drafts',0);
        Http::assertNothingSent();
    }
}
