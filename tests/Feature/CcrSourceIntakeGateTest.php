<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Ccr\CcrSourceIntakeGate;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CcrSourceIntakeGateTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    private function user(string $role): User
    {
        $user = User::factory()->create(['is_active'=>true]);
        $user->assignRole($role);
        return $user;
    }

    private function fixture(): array
    {
        $admin = $this->user('super-admin');
        $qa = $this->user('qa-reviewer');
        $now=now('UTC');
        $id=DB::table('ccr_kb_document_versions')->insertGetId([
            'document_code'=>'TEST-KB-16','version'=>1,'title'=>'Fictional source metadata',
            'document_type'=>'sop','source_identifier'=>'TEST-SOP-16','source_revision'=>'TEST-REV-A',
            'jurisdiction'=>'eu','area_code'=>'manufacturing','confidentiality'=>'restricted',
            'rights_basis'=>'not_recorded','access_scope'=>'admin_qa_only',
            'repository_reference'=>'TEST-VAULT/MFG/16','status'=>'technically_reviewed',
            'created_by_user_id'=>$admin->id,'created_at'=>$now,'updated_at'=>$now,
        ]);
        return compact('admin','qa','id');
    }

    private function payload(User $qa): array
    {
        return [
            'purpose'=>'assessment_evidence','declared_rights'=>'unverified',
            'handling_class'=>'restricted','processing_boundary'=>'internal_only',
            'storage_policy'=>'restricted_storage_pending','reviewer_user_id'=>$qa->id,
            'metadata_only_confirmed'=>'1',
        ];
    }

    public function test_metadata_request_and_independent_review_stay_fail_closed(): void
    {
        $f=$this->fixture();
        $this->actingAs($f['admin'])->get(route('ccr.source-intake.show',$f['id']))
            ->assertOk()->assertSee('NO_SOURCE_INTAKE_REQUEST');
        $this->post(route('ccr.source-intake.store',$f['id']),$this->payload($f['qa']))->assertRedirect();
        $r=DB::table('ccr_source_intake_gates')->first();
        $this->assertSame('submitted',$r->status);
        $this->assertSame(64,strlen($r->request_sha256));
        $this->actingAs($f['qa'])->get(route('ccr.source-intake.queue'))
            ->assertOk()->assertSee('TEST-KB-16');
        $this->get(route('ccr.source-intake.show',$f['id']))->assertOk()->assertSee('Record metadata-only decision');
        $this->post(route('ccr.source-intake.decide',$f['id']),[
            'decision'=>'metadata_checked',
            'review_reason'=>'The request classification and processing boundary were checked as metadata only.',
        ])->assertRedirect();
        $r=DB::table('ccr_source_intake_gates')->first();
        $report=app(CcrSourceIntakeGate::class)->report(DB::table('ccr_kb_document_versions')->first(),$r);
        $this->assertSame('METADATA_CHECKED_ONLY',$report['preflight']);
        $this->assertFalse($report['real_file_intake_enabled']);
        $this->assertFalse($report['external_ai_enabled']);
        $this->assertFalse($report['source_authorized']);
        $this->actingAs($f['admin'])->get(route('ccr.source-intake.show',$f['id']))
            ->assertOk()->assertSee('AI_PROCESSING_DISABLED')->assertSee('LICENSING_DOCUMENTATION_NOT_VERIFIED');
        $this->assertDatabaseCount('ccr_sme_responses',0);
    }

    public function test_access_duplicate_and_payload_controls(): void
    {
        $f=$this->fixture();
        $other=$this->user('qa-reviewer');
        $ra=$this->user('local-ra');
        $this->actingAs($ra)->get(route('ccr.source-intake.show',$f['id']))->assertForbidden();
        $this->post(route('ccr.source-intake.store',$f['id']),$this->payload($f['qa']))->assertForbidden();
        $this->actingAs($f['admin'])->post(route('ccr.source-intake.store',$f['id']),array_replace($this->payload($f['qa']),[
            'processing_boundary'=>'https://example.test/private',
        ]))->assertSessionHasErrors('processing_boundary');
        $this->post(route('ccr.source-intake.store',$f['id']),array_replace($this->payload($f['qa']),[
            'metadata_only_confirmed'=>null,
        ]))->assertSessionHasErrors('metadata_only_confirmed');
        $this->assertDatabaseCount('ccr_source_intake_gates',0);
        $this->post(route('ccr.source-intake.store',$f['id']),$this->payload($f['qa']))->assertRedirect();
        $this->post(route('ccr.source-intake.store',$f['id']),$this->payload($f['qa']))->assertStatus(409);
        $this->actingAs($other)->get(route('ccr.source-intake.show',$f['id']))->assertForbidden();
        $this->post(route('ccr.source-intake.decide',$f['id']),[
            'decision'=>'metadata_checked','review_reason'=>'Unassigned reviewer must not decide.',
        ])->assertForbidden();
        $this->assertDatabaseCount('ccr_source_intake_gates',1);
    }

    public function test_superseded_version_blocks_review_and_fingerprint_detects_changes(): void
    {
        $f=$this->fixture();
        $this->actingAs($f['admin'])->post(route('ccr.source-intake.store',$f['id']),$this->payload($f['qa']))->assertRedirect();
        $r=DB::table('ccr_source_intake_gates')->first();
        $doc=DB::table('ccr_kb_document_versions')->first();
        $this->assertSame('submitted', $r->status);
        DB::table('ccr_kb_document_versions')->where('id',$f['id'])->update(['source_revision'=>'TEST-REV-CHANGED']);
        $report=app(CcrSourceIntakeGate::class)->report(DB::table('ccr_kb_document_versions')->first(),$r);
        $this->assertContains('REQUEST_METADATA_INTEGRITY_MISMATCH',$report['blockers']);
        $this->actingAs($f['qa'])->post(route('ccr.source-intake.decide',$f['id']),[
            'decision'=>'metadata_checked','review_reason'=>'This invalid source revision must be blocked.',
        ])->assertStatus(409);
        $this->assertDatabaseHas('ccr_source_intake_gates',['id'=>$r->id,'status'=>'submitted']);
        $this->assertSame('technically_reviewed',$doc->status);
    }
}
