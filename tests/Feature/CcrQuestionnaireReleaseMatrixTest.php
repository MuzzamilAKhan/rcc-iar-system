<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CcrQuestionnaireReleaseMatrixTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    private function fixture(): array
    {
        $admin = User::factory()->create(['is_active'=>true]); $admin->assignRole('super-admin');
        $ra = User::factory()->create(['is_active'=>true]); $ra->assignRole('local-ra');
        $now = now('UTC');
        $id = DB::table('ccr_questionnaire_versions')->insertGetId([
            'catalog_code'=>'SYNTH-8D', 'version'=>1, 'area_code'=>'materials',
            'title'=>'Synthetic technical reference only', 'status'=>'draft',
            'source_reference'=>'TEST-DOC', 'source_revision'=>'Rev 1',
            'created_by_user_id'=>$admin->id, 'created_at'=>$now, 'updated_at'=>$now,
        ]);
        DB::table('ccr_questionnaire_questions')->insert([
            'questionnaire_version_id'=>$id,'question_key'=>'Q001','sort_order'=>1,
            'question_text'=>'PRIVATE TEST QUESTION DO NOT DISCLOSE',
            'response_type'=>'yes_no_uncertain','is_required'=>true,'created_at'=>$now,'updated_at'=>$now,
        ]);
        return [$admin, $ra, $id];
    }

    public function test_super_admin_sees_blocked_release_matrix_without_writes(): void
    {
        [$admin,, $id] = $this->fixture();
        $response = $this->actingAs($admin)->get(route('ccr.questionnaires.release-matrix',$id));
        $response->assertOk()->assertSee('NOT_RELEASED')
            ->assertSee('COMPANY_RELEASE_AUTHORITY')->assertSee('SOURCE_RIGHTS')
            ->assertSee('IMMUTABLE_ASSIGNMENT_BINDING')->assertSee('QUESTION_CONTENT_PRESENT')
            ->assertSee('NOT CONFIGURED')->assertDontSee('Submit for approval');
        $this->assertDatabaseCount('ccr_questionnaire_versions',1);
        $this->assertDatabaseCount('audit_logs',0);
    }

    public function test_stale_version_and_ambiguous_families_are_explicit_blockers(): void
    {
        [$admin,, $old] = $this->fixture();
        $now=now('UTC');
        DB::table('ccr_questionnaire_versions')->insert([
            ['catalog_code'=>'SYNTH-8D','version'=>2,'area_code'=>'materials',
              'title'=>'Newer synthetic revision','status'=>'draft','created_at'=>$now,'updated_at'=>$now],
            ['catalog_code'=>'OTHER-8D','version'=>1,'area_code'=>'materials',
              'title'=>'Second synthetic family','status'=>'draft','created_at'=>$now,'updated_at'=>$now],
        ]);
        $this->actingAs($admin)->get(route('ccr.questionnaires.release-matrix',$old))
            ->assertOk()->assertSee('LATEST_VERSION')->assertSee('UNAMBIGUOUS_AREA_CATALOG')
            ->assertSee('Catalog families in area: 2');
        $this->assertDatabaseCount('audit_logs',0);
    }

    public function test_unauthorized_role_cannot_view_admin_matrix(): void
    {
        [, $ra, $id] = $this->fixture();
        $this->actingAs($ra)->get(route('ccr.questionnaires.release-matrix',$id))->assertForbidden();
        auth()->logout();
        $this->get(route('ccr.questionnaires.release-matrix',$id))->assertRedirect(route('login'));
    }
}
