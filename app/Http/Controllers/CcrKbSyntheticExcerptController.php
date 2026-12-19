<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * CCR12: isolated fictional source excerpts. No external uploads, approved sources,
 * embeddings, API calls, operational knowledge access or AI retrieval.
 */
final class CcrKbSyntheticExcerptController
{
    private function admin(Request $request): void
    {
        abort_unless($request->user()->is_active && $request->user()->hasRole('super-admin'), 403);
    }

    private function version(int $id): object
    {
        $doc = DB::table('ccr_kb_document_versions')->where('id', $id)->first();
        abort_if($doc === null, 404);
        return $doc;
    }

    private function audit(int $actor, int $id, string $action, array $summary): void
    {
        $now = now('UTC');
        DB::table('audit_logs')->insert([
            'actor_user_id' => $actor, 'entity_type' => 'ccr_kb_synthetic_excerpt',
            'entity_id' => $id, 'action' => $action, 'old_values' => null,
            'new_values' => json_encode($summary, JSON_THROW_ON_ERROR),
            'created_at' => $now, 'updated_at' => $now,
        ]);
    }

    public function index(Request $request, int $id): View
    {
        $this->admin($request);
        $doc = $this->version($id);
        $items = DB::table('ccr_kb_synthetic_excerpts')->where('kb_version_id', $id)->orderByDesc('id')->get();
        $reviewers = User::role('qa-reviewer')->where('is_active', true)->where('id', '!=', $request->user()->id)->orderBy('name')->get(['id','name']);
        return view('ccr.kb-synthetic-excerpts', compact('doc','items','reviewers'));
    }

    public function store(Request $request, int $id): RedirectResponse
    {
        $this->admin($request);
        abort_unless(app()->environment('local', 'testing'), 403);
        $data = Validator::make($request->all(), [
            'locator' => ['required','regex:/\ATEST-LOC-[A-Z0-9-]{3,70}\z/'],
            'excerpt_text' => ['required','string','min:30','max:1200', 'regex:/\ATEST[: -]/i'],
            'reviewer_user_id' => ['required','integer','exists:users,id'],
            'synthetic_confirmed' => ['accepted'],
        ])->validate();
        $reviewer = User::find($data['reviewer_user_id']);
        abort_unless($reviewer && $reviewer->is_active && $reviewer->hasRole('qa-reviewer') && $reviewer->id !== $request->user()->id, 422);
        DB::transaction(function () use ($request, $id, $data, $reviewer) {
            $doc = $this->version($id);
            abort_unless($doc->status === 'technically_reviewed', 409);
            abort_unless((int) $doc->version === (int) DB::table('ccr_kb_document_versions')->where('document_code', $doc->document_code)->max('version'), 409);
            abort_if(DB::table('ccr_kb_synthetic_excerpts')->where('kb_version_id', $id)->count() >= 20, 422);
            $text = trim($data['excerpt_text']);
            $now = now('UTC');
            $itemId = DB::table('ccr_kb_synthetic_excerpts')->insertGetId([
                'kb_version_id' => $id, 'locator' => $data['locator'],
                'excerpt_text' => $text, 'content_sha256' => hash('sha256', $text),
                'jurisdiction' => $doc->jurisdiction, 'area_code' => $doc->area_code,
                'created_by_user_id' => $request->user()->id,
                'reviewer_user_id' => $reviewer->id, 'status' => 'submitted',
                'created_at' => $now, 'updated_at' => $now,
            ]);
            // Intentionally never put source text, locator or repository reference in audit logs.
            $this->audit((int) $request->user()->id, $itemId, 'ccr.kb.synthetic_excerpt_submitted', [
                'kb_version_id' => $id, 'status' => 'submitted',
            ]);
        });
        return redirect()->route('ccr.kb.excerpts.index', $id)->with('success', 'Fictional excerpt submitted for independent metadata review. NOT an approved knowledge source.');
    }

    public function queue(Request $request): View
    {
        abort_unless($request->user()->is_active && $request->user()->hasRole('qa-reviewer'), 403);
        $items = DB::table('ccr_kb_synthetic_excerpts as e')
            ->join('ccr_kb_document_versions as d', 'd.id', '=', 'e.kb_version_id')
            ->where('e.reviewer_user_id', $request->user()->id)
            ->select('e.*', 'd.document_code', 'd.version')->orderByDesc('e.id')->get();
        return view('ccr.kb-synthetic-queue', compact('items'));
    }

    public function show(Request $request, int $excerptId): View
    {
        $item = DB::table('ccr_kb_synthetic_excerpts')->where('id', $excerptId)->first();
        abort_if($item === null, 404);
        $user = $request->user();
        $admin = $user->is_active && $user->hasRole('super-admin');
        $reviewer = $user->is_active && $user->hasRole('qa-reviewer') && (int) $item->reviewer_user_id === (int) $user->id;
        abort_unless($admin || $reviewer, 403);
        $doc = $this->version((int) $item->kb_version_id);
        $integrity = hash_equals($item->content_sha256, hash('sha256', $item->excerpt_text));
        return view('ccr.kb-synthetic-show', compact('item','doc','admin','reviewer','integrity'));
    }

    public function decide(Request $request, int $excerptId): RedirectResponse
    {
        abort_unless($request->user()->is_active && $request->user()->hasRole('qa-reviewer'), 403);
        $data = Validator::make($request->all(), [
            'decision' => ['required', Rule::in(['metadata_checked','returned'])],
            'review_reason' => ['required','string','min:20','max:2000'],
        ])->validate();
        $versionId = DB::transaction(function () use ($request, $data, $excerptId): int {
            $item = DB::table('ccr_kb_synthetic_excerpts')->where('id',$excerptId)->lockForUpdate()->first();
            abort_if(!$item, 404);
            abort_unless($item->status === 'submitted', 409);
            abort_unless((int) $item->reviewer_user_id === (int) $request->user()->id
                && (int) $item->created_by_user_id !== (int) $request->user()->id, 403);
            abort_unless(hash_equals($item->content_sha256, hash('sha256', $item->excerpt_text)), 409);
            DB::table('ccr_kb_synthetic_excerpts')->where('id',$excerptId)->update([
                'status' => $data['decision'], 'review_reason' => trim($data['review_reason']),
                'reviewed_by_user_id' => $request->user()->id, 'reviewed_at' => now('UTC'), 'updated_at' => now('UTC'),
            ]);
            $this->audit((int) $request->user()->id, $excerptId, 'ccr.kb.synthetic_excerpt_review', ['status' => $data['decision']]);
            return (int) $item->kb_version_id;
        });
        return redirect()->route('ccr.kb.excerpts.show', $excerptId)->with('success','Independent fictional excerpt metadata decision recorded. No real source or license verified.');
    }

    public function search(Request $request): View
    {
        $this->admin($request);
        $q = trim((string) $request->query('q',''));
        $items = collect();
        if ($q !== '' && preg_match('/\ATEST[A-Z0-9 -]{0,56}\z/iD', $q)) {
            $items = DB::table('ccr_kb_synthetic_excerpts as e')
                ->join('ccr_kb_document_versions as d', 'd.id','=','e.kb_version_id')
                ->where('e.status','metadata_checked')
                ->where('d.status','technically_reviewed')
                ->where('e.excerpt_text','like','%'.$q.'%')
                ->whereRaw('d.version = (select max(v.version) from ccr_kb_document_versions v where v.document_code = d.document_code)')
                ->select('e.id','e.kb_version_id','e.locator','e.content_sha256','e.jurisdiction','e.area_code','d.document_code','d.version')
                ->orderByDesc('e.id')->limit(20)->get();
        }
        return view('ccr.kb-synthetic-search', compact('q','items'));
    }
}
