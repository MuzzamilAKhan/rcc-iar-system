<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Ccr\CcrQaSnapshot;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CcrCrbBallotTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    private function fixture(): array
    {
        $owner = User::factory()->create(['is_active' => true]); $owner->assignRole('global-ra');
        $admin = User::factory()->create(['is_active' => true]); $admin->assignRole('super-admin');
        $qa = User::factory()->create(['is_active' => true]); $qa->assignRole('qa-reviewer');
        $member = User::factory()->create(['is_active' => true]); $member->assignRole('crb-member');
        $other = User::factory()->create(['is_active' => true]); $other->assignRole('local-ra');
        $now = now('UTC');
        $id = DB::table('change_control_records')->insertGetId([
            'ccr_number' => 'CCR-CRB-BALLOT-'.uniqid(), 'created_by' => $owner->id,
            'title' => 'Synthetic CRB voting control', 'change_type' => 'materials',
            'current_state' => 'A', 'proposed_state' => 'B', 'reason_for_change' => 'Test',
            'change_duration' => 'permanent', 'status' => 'draft',
            'created_at' => $now, 'updated_at' => $now,
        ]);
        $board = DB::table('ccr_crb_boards')->insertGetId([
            'change_control_record_id' => $id, 'required_quorum' => 2,
            'governance_policy' => 'provisional_crb_v1', 'status' => 'configuring',
            'configured_by_user_id' => $admin->id, 'created_at' => $now, 'updated_at' => $now,
        ]);
        DB::table('ccr_crb_members')->insert([
            'board_id' => $board, 'user_id' => $member->id,
            'appointed_by_user_id' => $admin->id, 'participation' => 'member',
            'created_at' => $now, 'updated_at' => $now,
        ]);
        return [$owner, $admin, $qa, $member, $other, $id, $board];
    }

    public function test_open_ballot_is_rejected_when_preliminary_checks_or_qa_missing(): void
    {
        [$owner, $admin, , $member, , $id] = $this->fixture();
        $this->actingAs($owner)->post(route('ccr.crb.ballot.open', $id))->assertForbidden();
        $this->actingAs($member)->post(route('ccr.crb.ballot.open', $id))->assertForbidden();
        $this->actingAs($admin)->post(route('ccr.crb.ballot.open', $id))->assertStatus(409);
        $this->assertDatabaseCount('ccr_crb_ballots', 0);
        $this->assertDatabaseHas('change_control_records', ['id' => $id, 'status' => 'draft']);
    }

    public function test_member_queue_and_ballot_preview_are_scoped(): void
    {
        [$owner, $admin, , $member, $other, $id] = $this->fixture();
        $this->actingAs($admin)->get(route('ccr.crb.ballot.show', $id))->assertOk()->assertSee('Provisional CRB recommendations');
        $this->actingAs($member)->get(route('ccr.crb.ballot.show', $id))->assertOk()->assertSee('BLOCKED');
        $this->actingAs($owner)->get(route('ccr.crb.ballot.show', $id))->assertOk();
        $this->actingAs($other)->get(route('ccr.crb.ballot.show', $id))->assertForbidden();
    }

    public function test_no_votes_can_be_cast_without_valid_ready_ballot_even_with_manual_open_row(): void
    {
        [$owner, $admin, , $member, $other, $id, $board] = $this->fixture();
        $now = now('UTC');
        $ballot = DB::table('ccr_crb_ballots')->insertGetId([
            'board_id' => $board, 'opened_by_user_id' => $admin->id,
            'snapshot_hash' => app(CcrQaSnapshot::class)->hash($id),
            'status' => 'open', 'opened_at' => $now, 'created_at' => $now, 'updated_at' => $now,
        ]);
        $payload = ['vote' => 'recommend', 'rationale' => 'More than enough detail for synthetic review.'];
        $this->actingAs($other)->post(route('ccr.crb.ballot.vote', $id), $payload)->assertForbidden();
        $this->actingAs($member)->post(route('ccr.crb.ballot.vote', $id), $payload)->assertStatus(409);
        $this->actingAs($admin)->post(route('ccr.crb.ballot.close', $id))->assertStatus(409);
        $this->assertDatabaseCount('ccr_crb_votes', 0);
        $this->assertDatabaseHas('ccr_crb_ballots', ['id' => $ballot, 'status' => 'open']);
    }

    public function test_invalid_vote_payload_is_rejected_and_nothing_is_authorized(): void
    {
        [, $admin, , $member, , $id] = $this->fixture();
        $this->actingAs($member)->post(route('ccr.crb.ballot.vote', $id), [
            'vote' => 'approved', 'rationale' => 'short',
        ])->assertSessionHasErrors(['vote', 'rationale']);
        $this->assertDatabaseCount('ccr_crb_votes', 0);
        $this->assertDatabaseCount('ccr_crb_ballots', 0);
        $this->assertDatabaseHas('change_control_records', ['id' => $id, 'status' => 'draft']);
    }
}
