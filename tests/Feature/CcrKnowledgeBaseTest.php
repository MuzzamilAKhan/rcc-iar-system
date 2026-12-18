<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CcrKnowledgeBaseTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    private function user(string $role): User
    {
        $u = User::factory()->create(['is_active' => true]);
        $u->assignRole($role);
        return $u;
    }

    private function payload(array $changes = []): array
    {
        return array_replace([
            'document_code'=>'TEST-KB-001', 'title'=>'Synthetic Knowledge Source',
            'document_type'=>'sop', 'source_identifier'=>'TEST-SOP-001',
            'source_revision'=>'Rev A', 'jurisdiction'=>'eu', 'area_code'=>'design',
            'confidentiality'=>'internal', 'rights_basis'=>'not_recorded',
            'repository_reference'=>'TEST-VAULT/QA/001', 'metadata_only_confirmed'=>'1',
        ], $changes);
    }

    public function test_admin_can_create_immutable_metadata_only_draft_and_audit_is_redacted(): void
    {
        $admin = $this->user('super-admin');
        $this->actingAs($admin)->get(route('ccr.kb.index'))->assertOk()->assertSee('Controlled knowledge base');
        $this->get(route('ccr.kb.create'))->assertOk();
        $this->post(route('ccr.kb.store'), $this->payload())->assertRedirect();
        $this->assertDatabaseHas('ccr_kb_document_versions', ['document_code'=>'TEST-KB-001','version'=>1,'status'=>'draft','rights_basis'=>'not_recorded']);
        $record = DB::table('ccr_kb_document_versions')->first();
        $this->assertNull($record->submitted_at);
        $this->actingAs($admin)->get(route('ccr.kb.show', $record->id))->assertOk()->assertSee('NOT APPROVED / NOT AI ELIGIBLE');
        $audit = DB::table('audit_logs')->where('action','ccr.kb.draft_created')->first();
        $this->assertNotNull($audit);
        $this->assertStringNotContainsString('TEST-VAULT', (string) $audit->new_values);
        $this->assertStringNotContainsString('TEST-SOP-001', (string) $audit->new_values);
    }

    public function test_qa_independent_review_does_not_approve_and_new_revision_is_immutable(): void
    {
        $admin = $this->user('super-admin'); $qa = $this->user('qa-reviewer');
        $this->actingAs($admin)->post(route('ccr.kb.store'),$this->payload())->assertRedirect();
        $id = DB::table('ccr_kb_document_versions')->value('id');
        $this->post(route('ccr.kb.store'),$this->payload(['source_revision'=>'Rev B']))->assertSessionHasErrors('document_code');
        $this->post(route('ccr.kb.submit',$id), ['reviewer_user_id'=>$qa->id])->assertRedirect();
        $this->assertDatabaseHas('ccr_kb_document_versions',['id'=>$id,'status'=>'submitted']);
        $this->actingAs($qa)->get(route('ccr.kb.queue'))->assertOk()->assertSee('TEST-KB-001');
        $this->get(route('ccr.kb.show',$id))->assertOk();
        $this->post(route('ccr.kb.decide',$id),['decision'=>'technically_reviewed','review_reason'=>'Synthetic metadata reviewed. No source authenticity established.'])->assertRedirect();
        $this->assertDatabaseHas('ccr_kb_document_versions',['id'=>$id,'status'=>'technically_reviewed']);
        $this->post(route('ccr.kb.decide',$id),['decision'=>'returned','review_reason'=>'Another review attempt is forbidden.'])->assertStatus(409);
        $this->actingAs($admin)->post(route('ccr.kb.store'),$this->payload(['source_revision'=>'Rev B']))->assertRedirect();
        $this->assertDatabaseHas('ccr_kb_document_versions',['id'=>$id,'version'=>1,'source_revision'=>'Rev A']);
        $this->assertDatabaseHas('ccr_kb_document_versions',['document_code'=>'TEST-KB-001','version'=>2,'source_revision'=>'Rev B','status'=>'draft']);
    }

    public function test_qa_return_and_self_review_are_blocked(): void
    {
        $admin = $this->user('super-admin'); $qa = $this->user('qa-reviewer');
        $this->actingAs($admin)->post(route('ccr.kb.store'),$this->payload())->assertRedirect();
        $id = DB::table('ccr_kb_document_versions')->value('id');
        $this->post(route('ccr.kb.submit',$id),['reviewer_user_id'=>$admin->id])->assertStatus(422);
        $this->post(route('ccr.kb.submit',$id),['reviewer_user_id'=>$qa->id])->assertRedirect();
        $this->actingAs($qa)->post(route('ccr.kb.decide',$id),['decision'=>'returned','review_reason'=>'Return for newer draft revision metadata.'])->assertRedirect();
        $this->assertDatabaseHas('ccr_kb_document_versions',['id'=>$id,'status'=>'returned']);
        $this->actingAs($admin)->post(route('ccr.kb.store'),$this->payload(['source_revision'=>'Rev B']))->assertRedirect();
        $this->assertSame(2,DB::table('ccr_kb_document_versions')->count());
    }

    public function test_access_is_scoped_to_admin_and_assigned_qa(): void
    {
        $admin=$this->user('super-admin');$qa=$this->user('qa-reviewer');$other=$this->user('qa-reviewer');$ra=$this->user('local-ra');
        $this->actingAs($admin)->post(route('ccr.kb.store'),$this->payload())->assertRedirect();
        $id=DB::table('ccr_kb_document_versions')->value('id');
        $this->actingAs($ra)->get(route('ccr.kb.index'))->assertForbidden();
        $this->get(route('ccr.kb.show',$id))->assertForbidden();
        $this->post(route('ccr.kb.store'),$this->payload())->assertForbidden();
        $this->actingAs($other)->get(route('ccr.kb.show',$id))->assertForbidden();
        $this->actingAs($admin)->post(route('ccr.kb.submit',$id),['reviewer_user_id'=>$qa->id])->assertRedirect();
        $this->actingAs($other)->get(route('ccr.kb.show',$id))->assertForbidden();
        $this->post(route('ccr.kb.decide',$id),['decision'=>'technically_reviewed','review_reason'=>'Unauthorized decision must not be recorded.'])->assertForbidden();
        $this->actingAs($qa)->get(route('ccr.kb.show',$id))->assertOk();
        $this->assertDatabaseHas('ccr_kb_document_versions',['id'=>$id,'status'=>'submitted']);
    }

    public function test_invalid_metadata_and_no_document_ingestion(): void
    {
        $this->actingAs($this->user('super-admin'));
        $this->post(route('ccr.kb.store'),$this->payload(['metadata_only_confirmed'=>null]))->assertSessionHasErrors('metadata_only_confirmed');
        $this->post(route('ccr.kb.store'),$this->payload(['repository_reference'=>'https://private.example.com/secret']))->assertSessionHasErrors('repository_reference');
        $this->post(route('ccr.kb.store'),$this->payload(['jurisdiction'=>'fictional']))->assertSessionHasErrors('jurisdiction');
        $this->assertDatabaseCount('ccr_kb_document_versions',0);
        $this->assertDatabaseCount('audit_logs',0);
    }
}
