<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\View\View;

/** CCR6E.3: metadata for a separately company-approved SOP; not an approval engine. */
final class CcrPolicyApprovalEvidenceController
{
    private const FIELDS = ['approved_sop_reference','approved_sop_revision','approval_record_reference','approval_authority','source_approval_date','evidence_scope_and_limitations'];

    private function context(int $id): array
    {
        $ccr = DB::table('change_control_records')->where('id',$id)->first();
        abort_if(!$ccr,404);
        $policy = DB::table('ccr_authorization_policy_drafts')->where('change_control_record_id',$id)->first();
        abort_if(!$policy,404);
        $evidence = DB::table('ccr_policy_approval_evidence')->where('change_control_record_id',$id)->first();
        return [$ccr,$policy,$evidence];
    }

    private function audit(Request $request, int $id, string $action, array $old, array $new): void
    {
        $now=now('UTC');
        DB::table('audit_logs')->insert([
            'actor_user_id'=>$request->user()->id,'entity_type'=>'change_control_record','entity_id'=>$id,
            'action'=>$action,'old_values'=>json_encode($old,JSON_THROW_ON_ERROR),
            'new_values'=>json_encode($new,JSON_THROW_ON_ERROR),'created_at'=>$now,'updated_at'=>$now,
        ]);
    }

    public function show(Request $request, int $id): View
    {
        [$ccr,$policy,$evidence]=$this->context($id);
        abort_unless($request->user()->hasRole('super-admin') ||
            ((int)$policy->reviewer_user_id === (int)$request->user()->id && $request->user()->hasRole('qa-reviewer')),403);
        return view('ccr.policy-approval-evidence',compact('ccr','policy','evidence'));
    }

    public function save(Request $request, int $id): RedirectResponse
    {
        abort_unless($request->user()->hasRole('super-admin'),403);
        $input=Validator::make($request->all(),[
            'approved_sop_reference'=>['required','string','min:3','max:160'],
            'approved_sop_revision'=>['required','string','min:1','max:80'],
            'approval_record_reference'=>['required','string','min:3','max:160'],
            'approval_authority'=>['required','string','min:3','max:160'],
            'source_approval_date'=>['required','date','before_or_equal:today'],
            'evidence_scope_and_limitations'=>['required','string','min:30','max:5000'],
        ])->validate();
        foreach (self::FIELDS as $key) $input[$key]=trim($input[$key]);
        DB::transaction(function () use ($request,$id,$input) {
            $ccr=DB::table('change_control_records')->where('id',$id)->lockForUpdate()->first();
            abort_if(!$ccr,404);
            abort_unless($ccr->status==='draft',409,'CCR is locked.');
            $policy=DB::table('ccr_authorization_policy_drafts')->where('change_control_record_id',$id)->lockForUpdate()->first();
            abort_unless($policy && $policy->status==='reviewed' && (int)$policy->reviewed_revision===(int)$policy->revision,409,'Current policy draft must be independently technically reviewed.');
            $existing=DB::table('ccr_policy_approval_evidence')->where('change_control_record_id',$id)->lockForUpdate()->first();
            abort_unless(!$existing || in_array($existing->status,['draft','returned'],true),409,'Submitted or verified evidence is locked.');
            abort_unless($input['approved_sop_reference']===$policy->sop_identifier && $input['approved_sop_revision']===$policy->sop_revision,422,'Document reference must match the technically reviewed policy revision.');
            $before=[];
            if ($existing) {
                foreach (self::FIELDS as $key) $before[$key]=(string)$existing->{$key};
                if ($before===$input && (int)$existing->policy_revision_snapshot===(int)$policy->revision) return;
            }
            $now=now('UTC');
            $rev=$existing ? (int)$existing->revision+1 : 1;
            $data=array_merge($input,[
                'status'=>'draft','revision'=>$rev,'policy_revision_snapshot'=>$policy->revision,
                'recorded_by_user_id'=>$request->user()->id,'submitted_by_user_id'=>null,'submitted_at'=>null,
                'submitted_revision'=>null,'verified_by_user_id'=>null,'verified_at'=>null,
                'verified_revision'=>null,'verification_comment'=>null,'updated_at'=>$now,
            ]);
            if ($existing) DB::table('ccr_policy_approval_evidence')->where('id',$existing->id)->update($data);
            else DB::table('ccr_policy_approval_evidence')->insert(array_merge($data,['change_control_record_id'=>$id,'created_at'=>$now]));
            $this->audit($request,$id,'ccr.policy_evidence.draft_saved',
                ['revision'=>$existing?->revision,'fields'=>$before],['revision'=>$rev,'policy_revision_snapshot'=>$policy->revision,'fields'=>$input]);
        });
        return redirect()->route('ccr.policy-evidence.show',$id)->with('success','Approval evidence metadata draft saved. No company approval was issued.');
    }

    public function submit(Request $request, int $id): RedirectResponse
    {
        abort_unless($request->user()->hasRole('super-admin'),403);
        DB::transaction(function () use ($request,$id) {
            $ccr=DB::table('change_control_records')->where('id',$id)->lockForUpdate()->first(); abort_if(!$ccr,404);
            abort_unless($ccr->status==='draft',409);
            $policy=DB::table('ccr_authorization_policy_drafts')->where('change_control_record_id',$id)->lockForUpdate()->first();
            $evidence=DB::table('ccr_policy_approval_evidence')->where('change_control_record_id',$id)->lockForUpdate()->first();
            abort_unless($policy && $policy->status==='reviewed' && (int)$policy->reviewed_revision===(int)$policy->revision,409);
            abort_unless($evidence && in_array($evidence->status,['draft','returned'],true) && (int)$evidence->policy_revision_snapshot===(int)$policy->revision,409);
            $now=now('UTC');
            DB::table('ccr_policy_approval_evidence')->where('id',$evidence->id)->update([
                'status'=>'submitted','submitted_by_user_id'=>$request->user()->id,'submitted_at'=>$now,
                'submitted_revision'=>$evidence->revision,'verified_by_user_id'=>null,'verified_at'=>null,
                'verified_revision'=>null,'verification_comment'=>null,'updated_at'=>$now,
            ]);
            $this->audit($request,$id,'ccr.policy_evidence.submitted',['status'=>$evidence->status],['status'=>'submitted','revision'=>$evidence->revision]);
        });
        return redirect()->route('ccr.policy-evidence.show',$id)->with('success','Evidence reference submitted for independent verification; not company approved.');
    }

    public function decide(Request $request, int $id): RedirectResponse
    {
        $input=Validator::make($request->all(),[
            'decision'=>['required','in:verified,returned'],
            'verification_comment'=>['required','string','min:20','max:5000'],
            'source_checked'=>['nullable','in:1'],
        ])->validate();
        DB::transaction(function () use ($request,$id,$input) {
            $ccr=DB::table('change_control_records')->where('id',$id)->lockForUpdate()->first();abort_if(!$ccr,404);
            abort_unless($ccr->status==='draft',409);
            $policy=DB::table('ccr_authorization_policy_drafts')->where('change_control_record_id',$id)->lockForUpdate()->first();
            $evidence=DB::table('ccr_policy_approval_evidence')->where('change_control_record_id',$id)->lockForUpdate()->first();
            abort_unless($policy && $evidence && $evidence->status==='submitted',409);
            abort_unless($request->user()->hasRole('qa-reviewer') && (bool)$request->user()->is_active &&
                (int)$policy->reviewer_user_id===(int)$request->user()->id &&
                !in_array((int)$request->user()->id,[(int)$ccr->created_by,(int)$policy->drafted_by_user_id,(int)$evidence->recorded_by_user_id,(int)$evidence->submitted_by_user_id],true),403);
            abort_unless($policy->status==='reviewed' && (int)$policy->reviewed_revision===(int)$policy->revision &&
                (int)$evidence->policy_revision_snapshot===(int)$policy->revision &&
                (int)$evidence->submitted_revision===(int)$evidence->revision,409,'Source revision changed; resubmit evidence.');
            if ($input['decision']==='verified') {
                abort_unless(($input['source_checked'] ?? null)==='1',422,'Verify the controlled source independently before marking evidence verified.');
            }
            $now=now('UTC');
            DB::table('ccr_policy_approval_evidence')->where('id',$evidence->id)->update([
                'status'=>$input['decision'],'verified_by_user_id'=>$request->user()->id,
                'verified_at'=>$now,'verified_revision'=>$evidence->revision,
                'verification_comment'=>trim($input['verification_comment']),'updated_at'=>$now,
            ]);
            $this->audit($request,$id,'ccr.policy_evidence.reviewed',
                ['status'=>'submitted','revision'=>$evidence->revision],
                ['status'=>$input['decision'],'revision'=>$evidence->revision,'source_checked'=>($input['source_checked'] ?? null)==='1','comment'=>trim($input['verification_comment'])]);
        });
        return redirect()->route('ccr.policy-evidence.show',$id)->with('success','Independent evidence verification recorded. No formal SOP activation or CCR release.');
    }
}
