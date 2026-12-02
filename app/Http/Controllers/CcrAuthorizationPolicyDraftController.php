<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\View\View;

/** CCR6E.1: draft company-specific authorization rules. NEVER a formal policy approval. */
final class CcrAuthorizationPolicyDraftController
{
    private const FIELDS = ['sop_identifier','sop_revision','approval_authorities','independence_rules','required_evidence','market_release_rules','reassessment_triggers'];

    private function record(Request $request, int $id): object
    {
        $ccr = DB::table('change_control_records')->where('id', $id)->first();
        abort_if(!$ccr, 404);
        abort_unless($request->user()->hasRole('super-admin') || (int)$ccr->created_by === (int)$request->user()->id, 403);
        return $ccr;
    }

    public function show(Request $request, int $id): View
    {
        $ccr = $this->record($request, $id);
        $policy = DB::table('ccr_authorization_policy_drafts')->where('change_control_record_id', $id)->first();
        $reviewers = \App\Models\User::role('qa-reviewer')->where('is_active',true)->where('id','!=',$ccr->created_by)->where('id','!=',$policy?->drafted_by_user_id)->orderBy('name')->get(['id','name']);
        return view('ccr.authorization-policy-draft', compact('ccr','policy','reviewers'));
    }

    public function save(Request $request, int $id): RedirectResponse
    {
        abort_unless($request->user()->hasRole('super-admin'), 403);
        $existingPolicy = DB::table('ccr_authorization_policy_drafts')->where('change_control_record_id',$id)->first();
        abort_unless(!$existingPolicy || in_array($existingPolicy->status,['draft','returned'],true),409,'Policy review in progress or completed; editing locked.');
        $input = Validator::make($request->all(), [
            'sop_identifier' => ['required','string','min:3','max:120'],
            'sop_revision' => ['required','string','min:1','max:80'],
            'approval_authorities' => ['required','string','min:20','max:5000'],
            'independence_rules' => ['required','string','min:20','max:5000'],
            'required_evidence' => ['required','string','min:20','max:5000'],
            'market_release_rules' => ['required','string','min:20','max:5000'],
            'reassessment_triggers' => ['required','string','min:20','max:5000'],
        ])->validate();
        foreach (self::FIELDS as $field) $input[$field] = trim($input[$field]);
        $changed = DB::transaction(function () use ($request, $id, $input): bool {
            $ccr = DB::table('change_control_records')->where('id', $id)->lockForUpdate()->first();
            abort_if(!$ccr, 404);
            abort_unless($ccr->status === 'draft', 409, 'Only draft CCR policy notes can be edited.');
            $existing = DB::table('ccr_authorization_policy_drafts')->where('change_control_record_id', $id)->lockForUpdate()->first();
            abort_unless(!$existing || in_array($existing->status,['draft','returned'],true),409,'Policy review in progress or completed; editing locked.');
            $old = [];
            if ($existing) {
                foreach (self::FIELDS as $field) $old[$field] = (string)$existing->{$field};
                if ($old === $input) return false;
            }
            $now = now('UTC');
            $revision = $existing ? (int)$existing->revision + 1 : 1;
            $data = array_merge($input, ['status'=>'draft','revision'=>$revision,'drafted_by_user_id'=>$request->user()->id,
                'reviewed_by_user_id'=>null,'reviewed_at'=>null,'reviewed_revision'=>null,'review_comment'=>null,
                'submitted_at'=>null,'submitted_revision'=>null,'submitted_by_user_id'=>null,'updated_at'=>$now]);
            if ($existing) {
                DB::table('ccr_authorization_policy_drafts')->where('id', $existing->id)->update($data);
            } else {
                DB::table('ccr_authorization_policy_drafts')->insert(array_merge($data, ['change_control_record_id'=>$id,'created_at'=>$now]));
            }
            DB::table('audit_logs')->insert([
                'actor_user_id'=>$request->user()->id,'entity_type'=>'change_control_record','entity_id'=>$id,
                'action'=>'ccr.authorization_policy.draft_saved',
                'old_values'=>json_encode(['revision'=>$existing?->revision, 'fields'=>$old], JSON_THROW_ON_ERROR),
                'new_values'=>json_encode(['revision'=>$revision,'fields'=>$input,'status'=>'draft'], JSON_THROW_ON_ERROR),
                'created_at'=>$now,'updated_at'=>$now,
            ]);
            return true;
        });
        return redirect()->route('ccr.authorization-policy.show', $id)
            ->with('success', $changed ? 'Authorization policy DRAFT saved. No authorization or approval issued.' : 'No changes; draft revision unchanged.');
    }
}
