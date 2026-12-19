<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CcrKbSyntheticExcerptTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    private function account(string $role): User
    {
        $user=User::factory()->create(['is_active'=>true]);
        $user->assignRole($role);
        return $user;
    }

    private function reviewedVersion(User $admin, User $qa): int
    {
        $this->actingAs($admin)->post(route('ccr.kb.store'), [
            'document_code'=>'TEST-KB-12','title'=>'Synthetic Evidence Control SOP',
            'document_type'=>'sop','source_identifier'=>'TEST-SOP-12',
            'source_revision'=>'TEST-REV-A','jurisdiction'=>'eu','area_code'=>'design',
            'confidentiality'=>'internal','rights_basis'=>'not_recorded',
            'repository_reference'=>'TEST-VAULT/QA/012','metadata_only_confirmed'=>'1',
        ])->assertRedirect();
        $id=(int)DB::table('ccr_kb_document_versions')->value('id');
        $this->post(route('ccr.kb.submit',$id),['reviewer_user_id'=>$qa->id])->assertRedirect();
        $this->actingAs($qa)->post(route('ccr.kb.decide',$id),[
            'decision'=>'technically_reviewed','review_reason'=>'Only metadata reviewed; this is fictional material.',
        ])->assertRedirect();
        return $id;
    }

    private function payload(int $reviewer): array
    {
        return [
            'locator'=>'TEST-LOC-SECTION-01',
            'excerpt_text'=>'TEST: This fictional design verification procedure requires independent human evaluation.',
            'reviewer_user_id'=>$reviewer,
            'synthetic_confirmed'=>'1',
        ];
    }

    public function test_admin_can_submit_fictional_excerpt_with_integrity_hash_and_redacted_audit(): void
    {
        $admin=$this->account('super-admin');$qa=$this->account('qa-reviewer');
        $id=$this->reviewedVersion($admin,$qa);
        $this->actingAs($admin)->get(route('ccr.kb.excerpts.index',$id))->assertOk();
        $this->post(route('ccr.kb.excerpts.store',$id),$this->payload($qa->id))->assertRedirect();
        $record=DB::table('ccr_kb_synthetic_excerpts')->first();
        $this->assertSame('submitted',$record->status);
        $this->assertSame(hash('sha256',$record->excerpt_text),$record->content_sha256);
        $audit=DB::table('audit_logs')->where('action','ccr.kb.synthetic_excerpt_submitted')->first();
        $this->assertNotNull($audit);
        $this->assertStringNotContainsString('fictional design',strtolower($audit->new_values));
        $this->assertStringNotContainsString('TEST-LOC', $audit->new_values);
        $this->get(route('ccr.kb.excerpts.show',$record->id))->assertOk()->assertSee('Integrity check');
    }

    public function test_assigned_qa_reviews_only_metadata_then_admin_searches_latest_checked_locator(): void
    {
        $admin=$this->account('super-admin');$qa=$this->account('qa-reviewer');
        $id=$this->reviewedVersion($admin,$qa);
        $this->actingAs($admin)->post(route('ccr.kb.excerpts.store',$id),$this->payload($qa->id))->assertRedirect();
        $excerptId=(int)DB::table('ccr_kb_synthetic_excerpts')->value('id');
        $this->get(route('ccr.kb.excerpts.search',['q'=>'TEST']))->assertOk()->assertDontSee('TEST-LOC-SECTION-01');
        $this->actingAs($qa)->get(route('ccr.kb.excerpts.queue'))->assertOk()->assertSee('TEST-LOC-SECTION-01');
        $this->get(route('ccr.kb.excerpts.show',$excerptId))->assertOk();
        $this->post(route('ccr.kb.excerpts.decide',$excerptId),[
            'decision'=>'metadata_checked','review_reason'=>'Only fictional field completeness checked, never authenticity.',
        ])->assertRedirect();
        $this->assertDatabaseHas('ccr_kb_synthetic_excerpts',['id'=>$excerptId,'status'=>'metadata_checked']);
        $this->post(route('ccr.kb.excerpts.decide',$excerptId),[
            'decision'=>'returned','review_reason'=>'Second review must be rejected for immutable decision.',
        ])->assertStatus(409);
        $this->actingAs($admin)->get(route('ccr.kb.excerpts.search',['q'=>'TEST']))->assertOk()->assertSee('TEST-LOC-SECTION-01');
    }

    public function test_roles_and_non_synthetic_input_are_rejected(): void
    {
        $admin=$this->account('super-admin');$qa=$this->account('qa-reviewer');$ra=$this->account('local-ra');$other=$this->account('qa-reviewer');
        $id=$this->reviewedVersion($admin,$qa);
        $this->actingAs($admin)->post(route('ccr.kb.excerpts.store',$id),$this->payload($qa->id))->assertRedirect();
        $itemId=(int)DB::table('ccr_kb_synthetic_excerpts')->value('id');
        $this->post(route('ccr.kb.excerpts.store',$id),array_replace($this->payload($qa->id),[
            'locator'=>'https://real.example.com',
            'excerpt_text'=>'Actual restricted document content should never be added to the synthetic sandbox.',
        ]))->assertSessionHasErrors(['locator','excerpt_text']);
        $this->actingAs($ra)->get(route('ccr.kb.excerpts.search'))->assertForbidden();
        $this->get(route('ccr.kb.excerpts.show',$itemId))->assertForbidden();
        $this->actingAs($other)->get(route('ccr.kb.excerpts.show',$itemId))->assertForbidden();
        $this->actingAs($other)->post(route('ccr.kb.excerpts.decide',$itemId),[
            'decision'=>'metadata_checked','review_reason'=>'Independent fictional metadata check only.',
        ])->assertForbidden();
        $this->assertDatabaseCount('ccr_kb_synthetic_excerpts',1);
    }
}
