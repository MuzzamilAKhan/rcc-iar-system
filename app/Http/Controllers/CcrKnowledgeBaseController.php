<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Ccr\ImpactAreaCatalog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * CCR9: controlled metadata register only. Never stores document bodies, upload blobs,
 * approval evidence, embedding vectors, retrieval permissions or release flags.
 */
final class CcrKnowledgeBaseController
{
    private function admin(Request $request): void
    {
        abort_unless($request->user()->is_active && $request->user()->hasRole('super-admin'), 403);
    }

    private function qa(Request $request): void
    {
        abort_unless($request->user()->is_active && $request->user()->hasRole('qa-reviewer'), 403);
    }

    private function audit(int $actor, int $id, string $action, array $metadata): void
    {
        $now = now('UTC');
        DB::table('audit_logs')->insert([
            'actor_user_id' => $actor, 'entity_type' => 'ccr_kb_document_version', 'entity_id' => $id,
            'action' => $action, 'old_values' => null,
            'new_values' => json_encode($metadata, JSON_THROW_ON_ERROR),
            'created_at' => $now, 'updated_at' => $now,
        ]);
    }

    public function index(Request $request): View
    {
        $this->admin($request);
        $documents = DB::table('ccr_kb_document_versions')->orderBy('document_code')->orderByDesc('version')->get();
        return view('ccr.kb-index', compact('documents'));
    }

    public function create(Request $request): View
    {
        $this->admin($request);
        $areas = ImpactAreaCatalog::AREAS;
        return view('ccr.kb-create', compact('areas'));
    }

    public function store(Request $request): RedirectResponse
    {
        $this->admin($request);
        $data = Validator::make($request->all(), [
            'document_code' => ['required', 'string', 'min:3', 'max:80', 'regex:/\A[A-Z0-9][A-Z0-9_-]*\z/'],
            'title' => ['required', 'string', 'min:5', 'max:160'],
            'document_type' => ['required', Rule::in(['sop','standard','regulation','guidance','technical_file','other'])],
            'source_identifier' => ['required','string','min:3','max:160'],
            'source_revision' => ['required','string','max:80'],
            'jurisdiction' => ['required', Rule::in(['global','eu','gb','ni','us','other'])],
            'area_code' => ['nullable', Rule::in(array_keys(ImpactAreaCatalog::AREAS))],
            'confidentiality' => ['required', Rule::in(['internal','confidential','restricted','public_reference'])],
            'rights_basis' => ['required', Rule::in(['not_recorded','internal_claimed','licensed_claimed','public_claimed'])],
            'repository_reference' => ['required','string','min:3','max:160','regex:/\A[A-Z0-9][A-Z0-9_\/-]*\z/'],
            'metadata_only_confirmed' => ['accepted'],
        ])->validate();

        $id = DB::transaction(function () use ($request, $data): int {
            $history = DB::table('ccr_kb_document_versions')->where('document_code', $data['document_code'])
                ->lockForUpdate()->orderByDesc('version')->get();
            $latest = $history->first();
            if ($latest && in_array($latest->status, ['draft','submitted'], true)) {
                throw ValidationException::withMessages(['document_code' => 'Finish or return the previous draft before creating another version.']);
            }
            // No retroactive edits, even to returned versions.
            $version = $latest ? ((int) $latest->version + 1) : 1;
            $now = now('UTC');
            $id = DB::table('ccr_kb_document_versions')->insertGetId([
                'document_code' => $data['document_code'], 'version' => $version,
                'title' => trim($data['title']), 'document_type' => $data['document_type'],
                'source_identifier' => trim($data['source_identifier']), 'source_revision' => trim($data['source_revision']),
                'jurisdiction' => $data['jurisdiction'], 'area_code' => $data['area_code'] ?? null,
                'confidentiality' => $data['confidentiality'], 'rights_basis' => $data['rights_basis'],
                'access_scope' => 'admin_qa_only', 'repository_reference' => $data['repository_reference'],
                'status' => 'draft', 'created_by_user_id' => $request->user()->id,
                'created_at' => $now, 'updated_at' => $now,
            ]);
            // Audit metadata only; omit title, repository path and source identifiers.
            $this->audit((int) $request->user()->id, $id, 'ccr.kb.draft_created', [
                'document_code' => $data['document_code'], 'version' => $version,
                'status' => 'draft', 'document_type' => $data['document_type'],
            ]);
            return $id;
        });
        return redirect()->route('ccr.kb.show', $id)->with('success', 'Immutable metadata draft recorded. NOT approved or usable for AI.');
    }

    public function show(Request $request, int $id): View
    {
        $document = DB::table('ccr_kb_document_versions')->where('id', $id)->first();
        abort_if($document === null, 404);
        $admin = $request->user()->is_active && $request->user()->hasRole('super-admin');
        $reviewer = $request->user()->is_active && $request->user()->hasRole('qa-reviewer')
            && (int) $document->reviewer_user_id === (int) $request->user()->id;
        abort_unless($admin || $reviewer, 403);
        $reviewers = $admin && $document->status === 'draft'
            ? User::role('qa-reviewer')->where('is_active', true)->where('id','!=',$document->created_by_user_id)
                ->orderBy('name')->get(['id','name']) : collect();
        $latestVersion = (int) DB::table('ccr_kb_document_versions')->where('document_code', $document->document_code)->max('version');
        return view('ccr.kb-show', compact('document', 'admin', 'reviewer', 'reviewers', 'latestVersion'));
    }

    public function submit(Request $request, int $id): RedirectResponse
    {
        $this->admin($request);
        $data = Validator::make($request->all(), ['reviewer_user_id' => ['required','integer','exists:users,id']])->validate();
        DB::transaction(function () use ($request, $data, $id) {
            $doc = DB::table('ccr_kb_document_versions')->where('id', $id)->lockForUpdate()->first();
            abort_if($doc === null, 404);
            abort_unless($doc->status === 'draft', 409);
            abort_unless((int) $doc->version === (int) DB::table('ccr_kb_document_versions')->where('document_code',$doc->document_code)->max('version'), 409);
            $qa = User::find($data['reviewer_user_id']);
            abort_unless($qa && $qa->is_active && $qa->hasRole('qa-reviewer')
                && (int) $qa->id !== (int) $doc->created_by_user_id
                && (int) $qa->id !== (int) $request->user()->id, 422);
            DB::table('ccr_kb_document_versions')->where('id',$id)->update([
                'status' => 'submitted', 'reviewer_user_id' => $qa->id,
                'submitted_by_user_id' => $request->user()->id,
                'submitted_at' => now('UTC'), 'updated_at' => now('UTC'),
            ]);
            $this->audit((int) $request->user()->id, $id, 'ccr.kb.submitted', ['status'=>'submitted','reviewer_id'=>$qa->id]);
        });
        return redirect()->route('ccr.kb.show', $id)->with('success','Metadata submitted for independent QA review; not approved.');
    }

    public function queue(Request $request): View
    {
        $this->qa($request);
        $documents = DB::table('ccr_kb_document_versions')
            ->where('reviewer_user_id', $request->user()->id)->orderByDesc('id')->get();
        return view('ccr.kb-queue', compact('documents'));
    }

    public function decide(Request $request, int $id): RedirectResponse
    {
        $this->qa($request);
        $data = Validator::make($request->all(), [
            'decision' => ['required',Rule::in(['technically_reviewed','returned'])],
            'review_reason' => ['required','string','min:15','max:5000'],
        ])->validate();
        DB::transaction(function () use ($request, $data, $id) {
            $doc = DB::table('ccr_kb_document_versions')->where('id',$id)->lockForUpdate()->first();
            abort_if($doc === null, 404);
            abort_unless($doc->status === 'submitted', 409);
            abort_unless((int) $doc->reviewer_user_id === (int) $request->user()->id
                && (int) $doc->created_by_user_id !== (int) $request->user()->id
                && (int) $doc->submitted_by_user_id !== (int) $request->user()->id, 403);
            abort_unless((int) $doc->version === (int) DB::table('ccr_kb_document_versions')->where('document_code',$doc->document_code)->max('version'),409);
            DB::table('ccr_kb_document_versions')->where('id',$id)->update([
                'status'=>$data['decision'], 'reviewed_by_user_id'=>$request->user()->id,
                'reviewed_at'=>now('UTC'), 'review_reason'=>trim($data['review_reason']),
                'updated_at'=>now('UTC'),
            ]);
            // Never log the free-form comment, controlled document metadata, or source paths.
            $this->audit((int) $request->user()->id, $id, 'ccr.kb.technical_review', ['status'=>$data['decision']]);
        });
        return redirect()->route('ccr.kb.show',$id)->with('success','Technical metadata review recorded. No licensing clearance, source verification, operational approval or AI eligibility.');
    }
}
