<?php

namespace App\Services\Ccr;

use Illuminate\Support\Facades\DB;

/** CCR7D: advisory source trace and sequence comparison; NEVER grants release or use. */
final class CcrQuestionnaireReleaseReadiness
{
    public function inspect(int $id): array
    {
        $version = DB::table('ccr_questionnaire_versions')->where('id', $id)->first();
        abort_if($version === null, 404);
        $issues = [];
        $check = static function (bool $passes, string $message) use (&$issues): void {
            if (!$passes) $issues[] = $message;
        };

        $check(trim((string) $version->source_reference) !== '', 'Source document reference missing.');
        $check(trim((string) $version->source_revision) !== '', 'Source document revision missing.');
        $check($version->effective_date === null, 'Effective date is populated despite no authorized questionnaire release workflow.');
        $check(in_array($version->status, ['draft', 'submitted', 'reviewed', 'returned'], true), 'Unknown technical workflow status.');
        $check($version->created_by_user_id !== null, 'Draft creator provenance missing.');

        $events = DB::table('audit_logs')->where('entity_type', 'ccr_questionnaire_version')
            ->where('entity_id', $id)->whereIn('action', [
                'ccr.questionnaire.draft_created', 'ccr.questionnaire.submitted', 'ccr.questionnaire.technical_review',
            ])->orderBy('id')->get();
        $eventCheck = static function (string $action, ?int $actor) use ($events, $check): void {
            $matching = $events->where('action', $action);
            $check($matching->count() === 1, 'Expected exactly one '.$action.' audit event for this questionnaire version.');
            if ($matching->count() === 1) {
                $event = $matching->first();
                $check($actor !== null && (int) $event->actor_user_id === $actor, 'Actor mismatch or missing actor for '.$action.'.');
                $metadata = json_decode((string) $event->new_values, true);
                $check(is_array($metadata) && ($metadata['status'] ?? null) !== null, 'Missing/malformed status metadata for '.$action.'.');
            }
        };
        $eventCheck('ccr.questionnaire.draft_created', $version->created_by_user_id === null ? null : (int) $version->created_by_user_id);

        if (in_array($version->status, ['submitted', 'reviewed', 'returned'], true)) {
            $check($version->submitted_by_user_id !== null && $version->submitted_at !== null && $version->reviewer_user_id !== null, 'Submission actor, time or reviewer missing.');
            $eventCheck('ccr.questionnaire.submitted', $version->submitted_by_user_id === null ? null : (int) $version->submitted_by_user_id);
            $check($version->created_by_user_id !== null && $version->reviewer_user_id !== null &&
                (int) $version->created_by_user_id !== (int) $version->reviewer_user_id, 'Creator/reviewer independence not established.');
            $check($version->submitted_by_user_id !== null && $version->reviewer_user_id !== null &&
                (int) $version->submitted_by_user_id !== (int) $version->reviewer_user_id, 'Submitter/reviewer independence not established.');
        }
        if (in_array($version->status, ['reviewed', 'returned'], true)) {
            $check($version->reviewed_by_user_id !== null && $version->reviewed_at !== null &&
                mb_strlen(trim((string) $version->review_comment)) >= 15, 'Technical decision metadata or review reason missing.');
            $check($version->reviewed_by_user_id !== null && $version->reviewer_user_id !== null &&
                (int) $version->reviewed_by_user_id === (int) $version->reviewer_user_id, 'Technical decision actor is not assigned reviewer.');
            $check($version->submitted_at !== null && $version->reviewed_at !== null &&
                strtotime((string) $version->reviewed_at) >= strtotime((string) $version->submitted_at), 'Technical decision predates submission.');
            $eventCheck('ccr.questionnaire.technical_review', $version->reviewed_by_user_id === null ? null : (int) $version->reviewed_by_user_id);
        }
        if ($version->status === 'draft') {
            $check($version->submitted_at === null && $version->reviewed_at === null, 'Draft unexpectedly carries review timestamps.');
        }

        $current = DB::table('ccr_questionnaire_questions')->where('questionnaire_version_id', $id)
            ->orderBy('sort_order')->pluck('question_text')->all();
        $check(count($current) > 0, 'No questionnaire questions recorded.');
        $previous = DB::table('ccr_questionnaire_versions')->where('catalog_code', $version->catalog_code)
            ->where('version', '<', $version->version)->orderByDesc('version')->first();
        $old = $previous ? DB::table('ccr_questionnaire_questions')->where('questionnaire_version_id', $previous->id)
            ->orderBy('sort_order')->pluck('question_text')->all() : [];

        // LCS distinguishes exact additions/removals from unchanged text even when positions shift.
        // A rewrite is represented as removed + added; never infer semantic or regulatory significance.
        $m = count($old); $n = count($current);
        $dp = array_fill(0, $m + 1, array_fill(0, $n + 1, 0));
        for ($i = $m - 1; $i >= 0; --$i) {
            for ($j = $n - 1; $j >= 0; --$j) {
                $dp[$i][$j] = $old[$i] === $current[$j] ? 1 + $dp[$i + 1][$j + 1] : max($dp[$i + 1][$j], $dp[$i][$j + 1]);
            }
        }
        $rows = []; $i = 0; $j = 0; $counts = ['unchanged' => 0, 'added' => 0, 'removed' => 0];
        while ($i < $m || $j < $n) {
            if ($i < $m && $j < $n && $old[$i] === $current[$j]) {
                $rows[] = ['kind' => 'unchanged', 'old' => $old[$i], 'new' => $current[$j]]; ++$i; ++$j; ++$counts['unchanged'];
            } elseif ($j < $n && ($i === $m || $dp[$i][$j + 1] >= $dp[$i + 1][$j])) {
                $rows[] = ['kind' => 'added', 'old' => null, 'new' => $current[$j]]; ++$j; ++$counts['added'];
            } else {
                $rows[] = ['kind' => 'removed', 'old' => $old[$i], 'new' => null]; ++$i; ++$counts['removed'];
            }
        }
        // CCR7E: report reference-only draft metadata separately from legacy audit consistency.
        // Nothing here verifies external documents or authorizes release.
        $sourceEvidence = DB::table('ccr_questionnaire_source_evidence')
            ->where('questionnaire_version_id', $id)->orderBy('id')->get();
        $sourceIssues = [];
        if ($sourceEvidence->isEmpty()) {
            $sourceIssues[] = 'No draft source evidence reference recorded.';
        }
        foreach ($sourceEvidence as $entry) {
            if (trim((string) $entry->document_identifier) !== trim((string) $version->source_reference)
                || trim((string) $entry->document_revision) !== trim((string) $version->source_revision)) {
                $sourceIssues[] = 'Evidence #'.$entry->id.' source identifier/revision does not match questionnaire metadata.';
            }
            if (!in_array($entry->status, ['draft','submitted','verified','returned'], true)) {
                $sourceIssues[] = 'Evidence #'.$entry->id.' has an unknown review status.';
            }
            if (in_array($entry->status, ['submitted','verified','returned'], true)) {
                if (!$entry->submitted_by_user_id || !$entry->reviewer_user_id || !$entry->submitted_at
                    || (int)$entry->reviewer_user_id === (int)$entry->recorded_by_user_id
                    || ($version->created_by_user_id !== null && (int)$entry->reviewer_user_id === (int)$version->created_by_user_id)) {
                    $sourceIssues[] = 'Evidence #'.$entry->id.' submission/reviewer independence metadata inconsistent.';
                }
            }
            if (in_array($entry->status, ['verified','returned'], true)) {
                if (!$entry->reviewed_by_user_id || !$entry->reviewed_at || !$entry->review_comment
                    || (int)$entry->reviewed_by_user_id !== (int)$entry->reviewer_user_id) {
                    $sourceIssues[] = 'Evidence #'.$entry->id.' review decision metadata inconsistent.';
                }
            }
        }
        $evidenceStatuses = $sourceEvidence->countBy('status')->all();
        $hasRevisionMismatch = collect($sourceIssues)->contains(static fn ($issue) => str_contains($issue, 'source identifier/revision'));
        $sourceStatus = $sourceEvidence->isEmpty() ? 'NO_DRAFT_EVIDENCE'
            : ($hasRevisionMismatch ? 'REVISION_MISMATCH'
                : (count($sourceIssues) ? 'REQUIRES_EVIDENCE_REVIEW'
                    : (($evidenceStatuses['verified'] ?? 0) > 0 ? 'METADATA_REVIEWED_NOT_RELEASED' : 'DRAFT_METADATA_ONLY')));

        return [
            'source_evidence_count' => $sourceEvidence->count(),
            'source_evidence_status' => $sourceStatus,
            'source_evidence_status_counts' => $evidenceStatuses,
            'source_evidence_issues' => $sourceIssues,
            'version' => $version, 'previous' => $previous, 'issues' => $issues,
            'trace_status' => count($issues) ? 'REQUIRES_REVIEW' : 'CONSISTENT_METADATA',
            'comparison' => $rows, 'counts' => $counts,
            'authorization_status' => 'NOT_RELEASED', 'formal_approval_evidence' => 'NOT_CONFIGURED',
            'release_allowed' => false, 'sme_binding_allowed' => false, 'ai_generation_allowed' => false,
        ];
    }
}
