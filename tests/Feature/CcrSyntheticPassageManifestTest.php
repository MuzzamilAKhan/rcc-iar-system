<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Ccr\CcrSourceIntakeGate;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CcrSyntheticPassageManifestTest extends TestCase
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
        $u = User::factory()->create(['is_active' => true]); $u->assignRole($role); return $u;
    }

    private function fixture(): array
    {
        $admin=$this->user('super-admin'); $qa=$this->user('qa-reviewer');
        $now=now('UTC');
        $id=DB::table('ccr_kb_document_versions')->insertGetId([
            'document_code'=>'TEST-KB-18', 'version'=>1, 'title'=>'Fictional passage test',
            'document_type'=>'sop','source_identifier'=>'TEST-SOP-18', 'source_revision'=>'TEST-REV-A',
            'jurisdiction'=>'eu','area_code'=>'manufacturing','confidentiality'=>'restricted',
            'rights_basis'=>'not_recorded','access_scope'=>'admin_qa_only',
            'repository_reference'=>'TEST-VAULT/MFG/18','status'=>'technically_reviewed',
            'created_by_user_id'=>$admin->id,'created_at'=>$now,'updated_at'=>$now,
        ]);
        $doc=DB::table('ccr_kb_document_versions')->where('id',$id)->first();
        $declaration=(object)['purpose'=>'assessment_evidence','declared_rights'=>'unverified',
            'handling_class'=>'restricted','processing_boundary'=>'internal_only',
            'storage_policy'=>'restricted_storage_pending'];
        $gateId=DB::table('ccr_source_intake_gates')->insertGetId([
            'kb_version_id'=>$id,'purpose'=>$declaration->purpose,'declared_rights'=>$declaration->declared_rights,
            'handling_class'=>$declaration->handling_class,'processing_boundary'=>$declaration->processing_boundary,
            'storage_policy'=>$declaration->storage_policy,
            'request_sha256'=>app(CcrSourceIntakeGate::class)->fingerprint($doc,$declaration),
            'status'=>'metadata_checked','created_by_user_id'=>$admin->id,'reviewer_user_id'=>$qa->id,
            'review_decision'=>'metadata_checked','reviewed_by_user_id'=>$qa->id,
            'created_at'=>$now,'updated_at'=>$now,
        ]);
        $text='TEST: Invented process validation is required. TEST: Invented supplier review is documented.';
        $path='fictional/test-ccr18.sealed';
        Storage::disk('ccr17_synthetic')->put($path,Crypt::encryptString($text));
        DB::table('ccr_private_synthetic_files')->insert([
            'kb_version_id'=>$id,'intake_gate_id'=>$gateId,'storage_path'=>$path,
            'plaintext_sha256'=>hash('sha256',$text),'plaintext_bytes'=>strlen($text),
            'status'=>'stored_synthetic','created_by_user_id'=>$admin->id,
            'created_at'=>$now,'updated_at'=>$now,
        ]);
        return compact('admin','qa','id','path','text');
    }

    public function test_admin_and_assigned_qa_can_inspect_deterministic_manifest_without_ai_or_writes(): void
    {
        $f=$this->fixture(); $url=route('ccr.synthetic-passages.show',$f['id']);
        $this->actingAs($f['admin'])->get($url)->assertOk()
            ->assertSee('SYNTHETIC_PASSAGES_AVAILABLE')->assertSee('TEST-PASSAGE-001')
            ->assertSee('TEST-PASSAGE-002')->assertSee('Invented supplier review');
        $this->get($url.'?q=TEST')->assertOk()->assertSee('Matching fictional passages:')->assertSee('TEST-PASSAGE-002');
        $this->actingAs($f['qa'])->get($url)->assertOk()->assertSee('Invented process validation');
        $this->assertDatabaseCount('ccr_private_synthetic_files',1);
        $this->assertDatabaseCount('ccr_sme_responses',0);
    }

    public function test_revoked_ciphertext_tampering_and_superseded_version_hide_all_passages(): void
    {
        $f=$this->fixture(); $url=route('ccr.synthetic-passages.show',$f['id']);
        $this->actingAs($f['admin']);
        Storage::disk('ccr17_synthetic')->put($f['path'],'malformed');
        $this->get($url)->assertOk()->assertSee('SOURCE_CIPHERTEXT_OR_PLAINTEXT_INTEGRITY_INVALID')
            ->assertDontSee('Invented supplier review')->assertDontSee('TEST-PASSAGE-001');
        Storage::disk('ccr17_synthetic')->put($f['path'],Crypt::encryptString($f['text']));
        DB::table('ccr_private_synthetic_files')->update(['status'=>'revoked']);
        $this->get($url)->assertOk()->assertSee('SOURCE_REVOKED_OR_NOT_STORED')->assertDontSee('Invented supplier review');
        DB::table('ccr_private_synthetic_files')->update(['status'=>'stored_synthetic']);
        DB::table('ccr_kb_document_versions')->where('id',$f['id'])->update(['source_revision'=>'TEST-REV-CHANGED']);
        $this->get($url)->assertOk()->assertSee('SOURCE_PREFLIGHT_INTEGRITY_OR_REVIEW_INVALID')->assertDontSee('Invented supplier review');
    }

    public function test_unassigned_users_and_invalid_search_do_not_receive_passages(): void
    {
        $f=$this->fixture(); $url=route('ccr.synthetic-passages.show',$f['id']);
        $ra=$this->user('local-ra'); $other=$this->user('qa-reviewer');
        $this->actingAs($ra)->get($url)->assertForbidden();
        $this->actingAs($other)->get($url)->assertForbidden();
        $this->actingAs($f['admin'])->get($url.'?q=invalid')->assertOk()
            ->assertSee('Only TEST-prefixed fictional search phrases are allowed.')
            ->assertDontSee('Invented process validation');
    }
}
