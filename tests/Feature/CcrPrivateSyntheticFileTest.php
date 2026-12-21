<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CcrPrivateSyntheticFileTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        Storage::fake('ccr17_synthetic');
    }

    private function user(string $role): User
    {
        $u=User::factory()->create(['is_active'=>true]); $u->assignRole($role); return $u;
    }

    private function fixture(): array
    {
        $admin=$this->user('super-admin'); $qa=$this->user('qa-reviewer'); $now=now('UTC');
        $id=DB::table('ccr_kb_document_versions')->insertGetId([
            'document_code'=>'TEST-KB-17','version'=>1,'title'=>'Fictional private source metadata',
            'document_type'=>'sop','source_identifier'=>'TEST-SOP-17','source_revision'=>'TEST-REV-A',
            'jurisdiction'=>'eu','area_code'=>'manufacturing','confidentiality'=>'restricted',
            'rights_basis'=>'not_recorded','access_scope'=>'admin_qa_only',
            'repository_reference'=>'TEST-VAULT/MFG/17','status'=>'technically_reviewed',
            'created_by_user_id'=>$admin->id,'created_at'=>$now,'updated_at'=>$now,
        ]);
        $row=(object)[
            'purpose'=>'assessment_evidence','declared_rights'=>'unverified',
            'handling_class'=>'restricted','processing_boundary'=>'internal_only',
            'storage_policy'=>'restricted_storage_pending',
        ];
        $doc=DB::table('ccr_kb_document_versions')->where('id',$id)->first();
        DB::table('ccr_source_intake_gates')->insert([
            'kb_version_id'=>$id,'purpose'=>$row->purpose,'declared_rights'=>$row->declared_rights,
            'handling_class'=>$row->handling_class,'processing_boundary'=>$row->processing_boundary,
            'storage_policy'=>$row->storage_policy,
            'request_sha256'=>app(\App\Services\Ccr\CcrSourceIntakeGate::class)->fingerprint($doc,$row),
            'status'=>'metadata_checked','created_by_user_id'=>$admin->id,'reviewer_user_id'=>$qa->id,
            'review_decision'=>'metadata_checked','reviewed_by_user_id'=>$qa->id,
            'created_at'=>$now,'updated_at'=>$now,
        ]);
        return compact('admin','qa','id');
    }

    private function payload(string $text): array
    {
        return ['synthetic_file'=>UploadedFile::fake()->createWithContent('TEST-ONLY.txt',$text),
            'synthetic_only_confirmed'=>'1'];
    }

    public function test_encrypted_private_synthetic_round_trip_and_revoke(): void
    {
        $f=$this->fixture();
        $text='TEST: Invented manufacturing change review and validation example for offline QA testing.';
        $this->actingAs($f['admin'])->get(route('ccr.synthetic-file.show',$f['id']))->assertOk()
            ->assertSee('Encrypt and store synthetic test file');
        $this->post(route('ccr.synthetic-file.store',$f['id']),$this->payload($text))->assertRedirect();
        $r=DB::table('ccr_private_synthetic_files')->first();
        $this->assertSame(hash('sha256',$text),$r->plaintext_sha256);
        $this->assertStringNotContainsString('.txt',$r->storage_path);
        $blob=Storage::disk('ccr17_synthetic')->get($r->storage_path);
        $this->assertStringNotContainsString($text,$blob);
        $this->actingAs($f['qa'])->get(route('ccr.synthetic-file.show',$f['id']))
            ->assertOk()->assertSee('SYNTHETIC_INTEGRITY_MATCH')->assertSee('Invented manufacturing');
        $this->actingAs($f['admin'])->post(route('ccr.synthetic-file.revoke',$f['id']))->assertRedirect();
        $this->get(route('ccr.synthetic-file.show',$f['id']))->assertOk()->assertSee('REVOKED')->assertDontSee('Invented manufacturing');
        $this->assertDatabaseHas('ccr_private_synthetic_files',['id'=>$r->id,'status'=>'revoked']);
        $this->assertDatabaseCount('ccr_sme_responses',0);
    }

    public function test_role_scope_duplicate_and_invalid_content_blocked(): void
    {
        $f=$this->fixture(); $ra=$this->user('local-ra'); $otherQa=$this->user('qa-reviewer');
        $valid='TEST: Invented fictional source for secure storage validation only, with no real claims.';
        $this->actingAs($ra)->get(route('ccr.synthetic-file.show',$f['id']))->assertForbidden();
        $this->post(route('ccr.synthetic-file.store',$f['id']),$this->payload($valid))->assertForbidden();
        $this->actingAs($otherQa)->get(route('ccr.synthetic-file.show',$f['id']))->assertForbidden();
        $this->actingAs($f['admin'])->post(route('ccr.synthetic-file.store',$f['id']),$this->payload('Confidential company SOP text example'))->assertSessionHasErrors('synthetic_file');
        $this->post(route('ccr.synthetic-file.store',$f['id']),$this->payload('TEST: https://example.org confidential company SOP text example'))->assertSessionHasErrors('synthetic_file');
        $this->assertDatabaseCount('ccr_private_synthetic_files',0);
        $this->post(route('ccr.synthetic-file.store',$f['id']),$this->payload($valid))->assertRedirect();
        $this->post(route('ccr.synthetic-file.store',$f['id']),$this->payload($valid))->assertStatus(409);
        $this->assertDatabaseCount('ccr_private_synthetic_files',1);
    }

    public function test_tampered_ciphertext_fails_closed_and_source_revision_blocks_new_store(): void
    {
        $f=$this->fixture(); $text='TEST: A fictional source used to validate encrypted object integrity in a local test.';
        $this->actingAs($f['admin'])->post(route('ccr.synthetic-file.store',$f['id']),$this->payload($text))->assertRedirect();
        $r=DB::table('ccr_private_synthetic_files')->first();
        Storage::disk('ccr17_synthetic')->put($r->storage_path,'tampered');
        $this->get(route('ccr.synthetic-file.show',$f['id']))->assertOk()->assertSee('DECRYPTION_FAILED')->assertDontSee($text);
        $this->post(route('ccr.synthetic-file.revoke',$f['id']))->assertRedirect();
        DB::table('ccr_kb_document_versions')->where('id',$f['id'])->update(['source_revision'=>'TEST-REV-NEW']);
        $this->post(route('ccr.synthetic-file.store',$f['id']),$this->payload($text))->assertStatus(409);
    }
}
