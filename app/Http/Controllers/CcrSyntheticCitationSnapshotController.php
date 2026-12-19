<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Ccr\CcrSyntheticCitationBinding;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\View\View;
use Illuminate\Validation\Rule;

/** Super Admin captures fictional metadata; independent QA reviews only metadata. No genuine source access. */
final class CcrSyntheticCitationSnapshotController
{
    private function admin(Request $request): void
    {
        abort_unless($request->user()->is_active && $request->user()->hasRole('super-admin'), 403);
    }

    private function qa(Request $request): void
    {
        abort_unless($request->user()->is_active && $request->user()->hasRole('qa-reviewer'), 403);
    }

    private function audit(int $actor, int $id, string $action, string $state): void
    {
        $now=now('UTC');
        DB::table('audit_logs')->insert([
            'actor_user_id'=>$actor, 'entity_type'=>'ccr_synthetic_citation_snapshot', 'entity_id'=>$id,
            'action'=>$action,'old_values'=>null,
            'new_values'=>json_encode(['state'=>$state], JSON_THROW_ON_ERROR),
            'created_at'=>$now,'updated_at'=>$now,
        ]);
    }

    public function index(Request $request, int $draftId, CcrSyntheticCitationBinding $binding): View
    {
        $this->admin($request);
        $draft=DB::table('ccr_ai_assessment_drafts')->where('id',$draftId)->first();
        abort_if(!$draft,404);
        $assn=DB::table('ccr_sme_assignments')->where('id',$draft->ccr_sme_assignment_id)->first();
        abort_if(!$assn,409);
        $claims=DB::table('ccr_ai_evidence_claims')->where('draft_id',$draftId)->orderBy('id')->get();
        $snapshots=DB::table('ccr_synthetic_citation_snapshots')->where('draft_id',$draftId)->orderBy('id')->get();
        $existing=$snapshots->pluck('claim_id')->all();
        $eligible=[];
        foreach ($claims as $claim) {
            if (in_array($claim->id, $existing)) continue;
            $matches=$binding->candidates($claim, $assn);
            if (count($matches)===1) $eligible[]=['claim'=>$claim,'source'=>$matches[0]];
        }
        $statuses=[];
        foreach ($snapshots as $snapshot) $statuses[$snapshot->id]=$binding->status($snapshot);
        $reviewers=User::role('qa-reviewer')->where('is_active',true)->orderBy('name')->get(['id','name']);
        return view('ccr.ai-synthetic-citation-snapshots',compact('draft','claims','snapshots','eligible','statuses','reviewers'));
    }

    public function store(Request $request, int $draftId, CcrSyntheticCitationBinding $binding): RedirectResponse
    {
        $this->admin($request);
        abort_unless(app()->environment('local','testing'),403);
        $data=Validator::make($request->all(),[
            'claim_id'=>['required','integer'],
            'reviewer_user_id'=>['required','integer','exists:users,id'],
            'synthetic_confirmed'=>['accepted'],
        ])->validate();
        $qa=User::find($data['reviewer_user_id']);
        abort_unless($qa && $qa->is_active && $qa->hasRole('qa-reviewer') && (int)$qa->id !== (int)$request->user()->id,422);
        DB::transaction(function () use($request,$draftId,$data,$qa,$binding) {
            $draft=DB::table('ccr_ai_assessment_drafts')->where('id',$draftId)->lockForUpdate()->first();
            abort_if(!$draft,404);
            // Immutable diagnostic snapshot may capture an existing reviewed or submitted synthetic draft; no changes to it.
            $assignment=DB::table('ccr_sme_assignments')->where('id',$draft->ccr_sme_assignment_id)->first();
            abort_if(!$assignment,409);
            $claim=DB::table('ccr_ai_evidence_claims')->where('id',$data['claim_id'])->lockForUpdate()->first();
            abort_unless($claim && (int)$claim->draft_id===$draftId,404);
            abort_if(DB::table('ccr_synthetic_citation_snapshots')->where('claim_id',$claim->id)->exists(),409);
            $matches=$binding->candidates($claim,$assignment);
            abort_unless(count($matches)===1,409,'Exactly one checksum-valid reviewed synthetic source is required.');
            $source=$matches[0];
            $now=now('UTC');
            $row=(object)[
                'draft_id'=>$draftId,'claim_id'=>(int)$claim->id,'excerpt_id'=>(int)$source->id,
                'kb_version_id'=>(int)$source->kb_version_id,'document_code'=>$source->document_code,
                'document_version'=>(int)$source->version,'claim_slot'=>$claim->claim_slot,
                'reference_code'=>$claim->reference_code,'source_revision'=>$claim->source_revision,
                'jurisdiction'=>$claim->jurisdiction,'area_code'=>$assignment->area_code,
                'locator'=>$claim->locator,'source_sha256'=>$source->content_sha256,
            ];
            $fields=$binding->fields($row);
            $id=DB::table('ccr_synthetic_citation_snapshots')->insertGetId(array_merge($fields,[
                'snapshot_sha256'=>$binding->fingerprint($fields),'status'=>'submitted',
                'created_by_user_id'=>$request->user()->id,'reviewer_user_id'=>$qa->id,
                'created_at'=>$now,'updated_at'=>$now,
            ]));
            $this->audit((int)$request->user()->id,$id,'ccr.synthetic_citation_snapshot_captured','submitted');
        });
        return redirect()->route('ccr.ai.citations.index',$draftId)->with('success','Immutable fictional citation metadata snapshot recorded. NOT a verified citation.');
    }

    public function queue(Request $request): View
    {
        $this->qa($request);
        $items=DB::table('ccr_synthetic_citation_snapshots')->where('reviewer_user_id',$request->user()->id)->orderByDesc('id')->get();
        return view('ccr.ai-synthetic-citation-queue',compact('items'));
    }

    public function show(Request $request, int $snapshotId, CcrSyntheticCitationBinding $binding): View
    {
        $snapshot=DB::table('ccr_synthetic_citation_snapshots')->where('id',$snapshotId)->first();
        abort_if(!$snapshot,404);
        $user=$request->user();
        $admin=$user->is_active && $user->hasRole('super-admin');
        $reviewer=$user->is_active && $user->hasRole('qa-reviewer') && (int)$snapshot->reviewer_user_id===(int)$user->id;
        abort_unless($admin || $reviewer,403);
        $integrity=$binding->status($snapshot);
        return view('ccr.ai-synthetic-citation-show',compact('snapshot','admin','reviewer','integrity'));
    }

    public function decide(Request $request, int $snapshotId, CcrSyntheticCitationBinding $binding): RedirectResponse
    {
        $this->qa($request);
        $data=Validator::make($request->all(),[
            'decision'=>['required',Rule::in(['metadata_checked','returned'])],
            'review_reason'=>['required','string','min:20','max:2000'],
        ])->validate();
        DB::transaction(function () use($request,$snapshotId,$binding,$data) {
            $row=DB::table('ccr_synthetic_citation_snapshots')->where('id',$snapshotId)->lockForUpdate()->first();
            abort_if(!$row,404);
            abort_unless($row->status==='submitted',409);
            abort_unless((int)$row->reviewer_user_id===(int)$request->user()->id
                && (int)$row->created_by_user_id!==(int)$request->user()->id,403);
            abort_unless(!$binding->status($row)['reasons'],409,'A stale or corrupt snapshot cannot be reviewed.');
            DB::table('ccr_synthetic_citation_snapshots')->where('id',$snapshotId)->update([
                'status'=>$data['decision'],'review_reason'=>trim($data['review_reason']),
                'reviewed_by_user_id'=>$request->user()->id,'reviewed_at'=>now('UTC'),'updated_at'=>now('UTC'),
            ]);
            $this->audit((int)$request->user()->id,$snapshotId,'ccr.synthetic_citation_snapshot_review',$data['decision']);
        });
        return redirect()->route('ccr.ai.citations.show',$snapshotId)->with('success','Synthetic snapshot metadata decision recorded. No source authenticity, citation validity or AI release.');
    }
}
