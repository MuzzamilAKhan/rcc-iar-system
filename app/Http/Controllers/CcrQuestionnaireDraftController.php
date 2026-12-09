<?php

namespace App\Http\Controllers;

use App\Services\Ccr\ImpactAreaCatalog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Illuminate\Validation\ValidationException;

/** CCR7B: manual controlled SOURCE draft entry; never releases questions to assessments or AI. */
final class CcrQuestionnaireDraftController
{
    private function requireAdmin(Request $request): void
    {
        abort_unless($request->user()->is_active && $request->user()->hasRole('super-admin'), 403);
    }

    public function create(Request $request): View
    {
        $this->requireAdmin($request);
        $areas = ImpactAreaCatalog::AREAS;
        return view('ccr.questionnaire-create', compact('areas'));
    }

    public function store(Request $request): RedirectResponse
    {
        $this->requireAdmin($request);
        $data = Validator::make($request->all(), [
            'area_code' => ['required', Rule::in(array_keys(ImpactAreaCatalog::AREAS))],
            'catalog_code' => ['required', 'string', 'min:3', 'max:80', 'regex:/\A[A-Z0-9][A-Z0-9_-]*\z/'],
            'title' => ['required', 'string', 'min:5', 'max:160'],
            'source_reference' => ['required', 'string', 'min:3', 'max:160'],
            'source_revision' => ['required', 'string', 'max:80'],
            'scope_notes' => ['nullable', 'string', 'max:2000'],
            'questions' => ['required', 'string', 'max:50000'],
            'content_authorized' => ['accepted'],
        ])->validate();
        $lines = preg_split('/\r\n|\r|\n/', trim($data['questions']));
        $lines = array_values(array_filter(array_map('trim', $lines), static fn ($line) => $line !== ''));
        if (count($lines) < 1 || count($lines) > 40) {
            throw ValidationException::withMessages(['questions' => 'Enter 1 to 40 non-empty question lines.']);
        }
        foreach ($lines as $index => $line) {
            if (mb_strlen($line) < 10 || mb_strlen($line) > 1000) {
                throw ValidationException::withMessages(['questions' => 'Each question must contain 10 to 1000 characters (line '.($index + 1).').']);
            }
        }
        $version = DB::transaction(function () use ($request, $data, $lines): int {
            // Serialize draft revisions of an existing catalog. Unique DB constraint is the final guard.
            $existing = DB::table('ccr_questionnaire_versions')
                ->where('catalog_code', $data['catalog_code'])->lockForUpdate()->get(['version','area_code']);
            if ($existing->contains(static fn ($v) => $v->area_code !== $data['area_code'])) {
                throw ValidationException::withMessages(['catalog_code' => 'This catalog code already belongs to another assessment area.']);
            }
            $next = ((int) $existing->max('version')) + 1;
            $now = now('UTC');
            $id = DB::table('ccr_questionnaire_versions')->insertGetId([
                'catalog_code' => $data['catalog_code'],
                'version' => $next,
                'area_code' => $data['area_code'],
                'title' => trim($data['title']),
                'status' => 'draft',
                'created_by_user_id' => $request->user()->id,
                'source_reference' => trim($data['source_reference']),
                'source_revision' => trim($data['source_revision']),
                'scope_notes' => trim($data['scope_notes'] ?? '') ?: null,
                'effective_date' => null, // must never imply source is effective or released
                'created_at' => $now, 'updated_at' => $now,
            ]);
            $records = [];
            foreach ($lines as $index => $line) {
                $records[] = [
                    'questionnaire_version_id' => $id,
                    'question_key' => sprintf('Q%03d', $index + 1),
                    'sort_order' => $index + 1,
                    'question_text' => $line,
                    'response_type' => 'yes_no_uncertain',
                    'is_required' => true,
                    'created_at' => $now, 'updated_at' => $now,
                ];
            }
            DB::table('ccr_questionnaire_questions')->insert($records);
            // Do not log restricted text or source document bodies.
            DB::table('audit_logs')->insert([
                'actor_user_id' => $request->user()->id,
                'entity_type' => 'ccr_questionnaire_version', 'entity_id' => $id,
                'action' => 'ccr.questionnaire.draft_created', 'old_values' => null,
                'new_values' => json_encode(['catalog_code' => $data['catalog_code'],
                    'area_code' => $data['area_code'], 'version' => $next,
                    'question_count' => count($records), 'status' => 'draft'], JSON_THROW_ON_ERROR),
                'created_at' => $now, 'updated_at' => $now,
            ]);
            return $next;
        });
        return redirect()->route('ccr.questionnaires.index')->with('success',
            'Questionnaire draft version '.$version.' recorded. No approval, activation, SME binding or AI use.');
    }
}
