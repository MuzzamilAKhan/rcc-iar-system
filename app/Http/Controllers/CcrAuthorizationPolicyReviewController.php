<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\View\View;

/** CCR6E.2: technical review of a company POLICY DRAFT, never formal company approval. */
final class CcrAuthorizationPolicyReviewController
{
    private function audit(Request $request, int $id, string $action, array $old, array $new): void
    {
        $now = now('UTC');
        DB::table('audit_logs')->insert([
            'actor_user_id'=>$request->user()->id, 'entity_type'=>'change_control_record', 'entity_id'=>$id,
            'action'=>$action, 'old_values'=>json_encode($old,JSON_THROW_ON_ERROR),
            'new_values'=>json_encode($new,JSON_THROW_ON_ERROR), 'created_at'=>$now, 'updated_at'=>$now,
        ]);
    }

    private function eligibleReviewer(?User $reviewer, object $ccr, object $policy): bool
    {
        return $reviewer !== null && (bool)$reviewer->is_active && $reviewer->hasRole('qa-reviewer')
            && (int)$reviewer->id !== (int)$ccr->created_by
            && (int)$reviewer->id !== (int)$policy->drafted_by_user_id;
    }

    public function queue(Request $request): View
    {
        abort_unless($request->user()->hasRole('qa-reviewer'), 403);
        $items = DB::table('ccr_authorization_policy_drafts as p')
            ->join('change_control_records as c', 'c.id', '=', 'p.change_control_record_id')
            ->where('p.reviewer_user_id', $request->user()->id)
            ->select('p.change_control_record_id','p.status','p.revision','c.ccr_number','c.title')
            ->orderByDesc('p.id')->paginate(20);
        return view('ccr.authorization-policy-review-queue', compact('items'));
    }

    public function show(Request $request, int $id): View
    {
        $ccr = DB::table('change_control_records')->where('id',$id)->first();
        abort_if(!$ccr,404);
        $policy = DB::table('ccr_authorization_policy_drafts')->where('change_control_record_id',$id)->first();
        abort_if(!$policy,404);
        abort_unless($request->user()->hasRole('super-admin') ||
            ((int)$policy->reviewer_user_id === (int)$request->user()->id && $request->user()->hasRole('qa-reviewer')),403);
        return view('ccr.authorization-policy-review',compact('ccr','policy'));
    }

    public function submit(Request $request, int $id): RedirectResponse
    {
        abort_unless($request->user()->hasRole('super-admin'),403);
        $input=Validator::make($request->all(),[
            'reviewer_user_id'=>['required','integer','exists:users,id'],
        ])->validate();
        DB::transaction(function () use ($request,$id,$input) {
            $ccr=DB::table('change_control_records')->where('id',$id)->lockForUpdate()->first();
            abort_if(!$ccr,404);
            abort_unless($ccr->status==='draft',409,'CCR is locked.');
            $policy=DB::table('ccr_authorization_policy_drafts')->where('change_control_record_id',$id)->lockForUpdate()->first();
            abort_unless($policy && in_array($policy->status,['draft','returned'],true),409,'Only draft/returned policies can be submitted.');
            $reviewer=User::find($input['reviewer_user_id']);
            abort_unless($this->eligibleReviewer($reviewer,$ccr,$policy),422,'Choose an active, independent QA reviewer.');
            // Keep original reviewer across resubmissions to avoid untracked reviewer substitution.
            abort_unless(!$policy->reviewer_user_id || (int)$policy->reviewer_user_id===(int)$reviewer->id,409,'Reviewer cannot be silently changed.');
            $now=now('UTC');
            DB::table('ccr_authorization_policy_drafts')->where('id',$policy->id)->update([
                'status'=>'submitted', 'reviewer_user_id'=>$reviewer->id,
                'submitted_by_user_id'=>$request->user()->id, 'submitted_revision'=>$policy->revision, 'submitted_at'=>$now,
                'reviewed_by_user_id'=>null,'reviewed_at'=>null,'reviewed_revision'=>null,'review_comment'=>null,'updated_at'=>$now,
            ]);
            $this->audit($request,$id,'ccr.authorization_policy.submitted',
                ['status'=>$policy->status,'revision'=>$policy->revision],
                ['status'=>'submitted','revision'=>$policy->revision,'reviewer_user_id'=>$reviewer->id]);
        });
        return redirect()->route('ccr.authorization-policy.show',$id)->with('success','Policy draft submitted for independent technical review. Not company approved.');
    }

    public function decide(Request $request, int $id): RedirectResponse
    {
        $input=Validator::make($request->all(),[
            'decision'=>['required','in:reviewed,returned'],
            'review_comment'=>['required','string','min:15','max:5000'],
        ])->validate();
        DB::transaction(function () use ($request,$id,$input) {
            $ccr=DB::table('change_control_records')->where('id',$id)->lockForUpdate()->first();
            abort_if(!$ccr,404);
            abort_unless($ccr->status==='draft',409,'CCR is locked.');
            $policy=DB::table('ccr_authorization_policy_drafts')->where('change_control_record_id',$id)->lockForUpdate()->first();
            abort_unless($policy && $policy->status==='submitted',409,'Only submitted policy drafts can be reviewed.');
            abort_unless((int)$policy->reviewer_user_id===(int)$request->user()->id &&
                $this->eligibleReviewer($request->user(),$ccr,$policy) &&
                (int)$policy->submitted_by_user_id!==(int)$request->user()->id,403);
            abort_unless((int)$policy->submitted_revision===(int)$policy->revision,409,'Draft changed after submission; resubmit required.');
            $now=now('UTC');
            DB::table('ccr_authorization_policy_drafts')->where('id',$policy->id)->update([
                'status'=>$input['decision'],'reviewed_by_user_id'=>$request->user()->id,
                'reviewed_revision'=>$policy->revision,'reviewed_at'=>$now,
                'review_comment'=>trim($input['review_comment']),'updated_at'=>$now,
            ]);
            $this->audit($request,$id,'ccr.authorization_policy.reviewed',
                ['status'=>'submitted','revision'=>$policy->revision],
                ['status'=>$input['decision'],'revision'=>$policy->revision,'comment'=>trim($input['review_comment'])]);
        });
        return redirect()->route('ccr.authorization-policy.review.show',$id)
            ->with('success','Independent technical review recorded. NOT a formal company policy approval.');
    }
}
