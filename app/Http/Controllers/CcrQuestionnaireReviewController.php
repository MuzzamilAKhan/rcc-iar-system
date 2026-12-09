<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\View\View;

/** CCR7C: independent technical review only; NEVER approval, release, AI or SME use. */
final class CcrQuestionnaireReviewController
{
    private function admin(Request $request): void
    {
        abort_unless($request->user()->is_active && $request->user()->hasRole('super-admin'), 403);
    }

    private function qa(Request $request): void
    {
        abort_unless($request->user()->is_active && $request->user()->hasRole('qa-reviewer'), 403);
    }

    private function audit(Request $request, object $version, string $action, string $oldStatus, string $newStatus): void
    {
        $now = now('UTC');
        DB::table('audit_logs')->insert([
            'actor_user_id' => $request->user()->id,
            'entity_type' => 'ccr_questionnaire_version',
            'entity_id' => $version->id,
            'action' => $action,
            'old_values' => json_encode(['status' => $oldStatus], JSON_THROW_ON_ERROR),
            'new_values' => json_encode([
                'status' => $newStatus,
                'catalog_code' => $version->catalog_code,
                'version' => $version->version,
                'reviewer_user_id' => $version->reviewer_user_id,
            ], JSON_THROW_ON_ERROR),
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    public function queue(Request $request): View
    {
        $this->qa($request);
        $items = DB::table('ccr_questionnaire_versions')
            ->where('reviewer_user_id', $request->user()->id)
            ->whereIn('status', ['submitted', 'reviewed', 'returned'])
            ->orderByDesc('submitted_at')->paginate(20);
        return view('ccr.questionnaire-review-queue', compact('items'));
    }

    public function show(Request $request, int $id): View
    {
        $version = DB::table('ccr_questionnaire_versions')->where('id', $id)->first();
        abort_if(!$version, 404);
        $isAdmin = $request->user()->is_active && $request->user()->hasRole('super-admin');
        $isReviewer = $request->user()->is_active && $request->user()->hasRole('qa-reviewer')
            && (int) $version->reviewer_user_id === (int) $request->user()->id;
        abort_unless($isAdmin || $isReviewer, 403);
        $previous = DB::table('ccr_questionnaire_versions')
            ->where('catalog_code', $version->catalog_code)->where('version', '<', $version->version)
            ->orderByDesc('version')->first();
        $currentQuestions = DB::table('ccr_questionnaire_questions')->where('questionnaire_version_id', $id)
            ->orderBy('sort_order')->get();
        $previousQuestions = $previous ? DB::table('ccr_questionnaire_questions')
            ->where('questionnaire_version_id', $previous->id)->orderBy('sort_order')->get() : collect();
        $maxQuestions = max($currentQuestions->count(), $previousQuestions->count());
        $comparison = [];
        for ($i = 0; $i < $maxQuestions; $i++) {
            $before = $previousQuestions->get($i)?->question_text;
            $after = $currentQuestions->get($i)?->question_text;
            $comparison[] = [
                'position' => $i + 1,
                'old' => $before,
                'new' => $after,
                'changed' => $before !== $after
            ];
        }
        $reviewers = $isAdmin ? User::role('qa-reviewer')->where('is_active', true)
            ->where('id', '!=', (int) $version->created_by_user_id)->orderBy('name')->get(['id', 'name']) : collect();
        $latest = (int) DB::table('ccr_questionnaire_versions')->where('catalog_code', $version->catalog_code)->max('version');
        return view('ccr.questionnaire-review', compact('version', 'previous', 'comparison', 'reviewers', 'isAdmin', 'isReviewer', 'latest'));
    }

    public function submit(Request $request, int $id): RedirectResponse
    {
        $this->admin($request);
        $input = Validator::make($request->all(), [
            'reviewer_user_id' => ['required', 'integer', 'exists:users,id'],
        ])->validate();
        DB::transaction(function () use ($request, $id, $input) {
            $version = DB::table('ccr_questionnaire_versions')->where('id', $id)->lockForUpdate()->first();
            abort_if(!$version, 404);
            abort_unless($version->status === 'draft', 409, 'Only draft versions can be submitted. Returned drafts require a new version.');
            abort_unless((int) $version->version === (int) DB::table('ccr_questionnaire_versions')
                ->where('catalog_code', $version->catalog_code)->max('version'), 409, 'Only latest version may be submitted.');
            abort_unless($version->created_by_user_id, 409, 'Draft creator provenance is missing.');
            $reviewer = User::find($input['reviewer_user_id']);
            abort_unless(
                $reviewer && $reviewer->is_active && $reviewer->hasRole('qa-reviewer')
                    && (int) $reviewer->id !== (int) $version->created_by_user_id
                    && (int) $reviewer->id !== (int) $request->user()->id,
                422,
                'Choose an active, independent QA reviewer.'
            );
            abort_unless(
                DB::table('ccr_questionnaire_questions')->where('questionnaire_version_id', $id)->exists(),
                409,
                'Cannot review an empty questionnaire.'
            );
            $now = now('UTC');
            DB::table('ccr_questionnaire_versions')->where('id', $id)->update([
                'status' => 'submitted',
                'reviewer_user_id' => $reviewer->id,
                'submitted_by_user_id' => $request->user()->id,
                'submitted_at' => $now,
                'updated_at' => $now,
            ]);
            $version->reviewer_user_id = $reviewer->id;
            $this->audit($request, $version, 'ccr.questionnaire.submitted', 'draft', 'submitted');
        });
        return redirect()->route('ccr.questionnaires.review.show', $id)
            ->with('success', 'Draft submitted for technical QA review. NOT approved or activated.');
    }

    public function decide(Request $request, int $id): RedirectResponse
    {
        $this->qa($request);
        $input = Validator::make($request->all(), [
            'decision' => ['required', 'in:reviewed,returned'],
            'review_comment' => ['required', 'string', 'min:15', 'max:5000'],
        ])->validate();
        DB::transaction(function () use ($request, $id, $input) {
            $version = DB::table('ccr_questionnaire_versions')->where('id', $id)->lockForUpdate()->first();
            abort_if(!$version, 404);
            abort_unless($version->status === 'submitted', 409, 'Only submitted drafts can be reviewed.');
            abort_unless((int) $version->reviewer_user_id === (int) $request->user()->id &&
                (int) $version->created_by_user_id !== (int) $request->user()->id &&
                (int) $version->submitted_by_user_id !== (int) $request->user()->id, 403);
            abort_unless((int) $version->version === (int) DB::table('ccr_questionnaire_versions')
                ->where('catalog_code', $version->catalog_code)->max('version'), 409, 'Newer version exists.');
            $now = now('UTC');
            DB::table('ccr_questionnaire_versions')->where('id', $id)->update([
                'status' => $input['decision'],
                'reviewed_by_user_id' => $request->user()->id,
                'reviewed_at' => $now,
                'review_comment' => trim($input['review_comment']),
                'updated_at' => $now,
            ]);
            $this->audit($request, $version, 'ccr.questionnaire.technical_review', 'submitted', $input['decision']);
        });
        return redirect()->route('ccr.questionnaires.review.show', $id)
            ->with('success', 'Technical review recorded. NOT formal approval, activation or AI authorization.');
    }
}
