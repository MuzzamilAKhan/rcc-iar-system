<?php

namespace App\Services\Ccr;

use Illuminate\Support\Facades\DB;

/**
 * CCR8D: a non-authorizing, Super Admin-only questionnaire release prerequisite matrix.
 * Computed on demand, no mutations and no company sign-off inference.
 */
final class CcrQuestionnaireReleaseMatrix
{
    public function inspect(int $versionId): array
    {
        $version = DB::table('ccr_questionnaire_versions')->where('id', $versionId)->first();
        abort_if($version === null, 404);

        $latest = DB::table('ccr_questionnaire_versions')
            ->where('catalog_code', $version->catalog_code)
            ->orderByDesc('version')->orderByDesc('id')->first();
        $families = DB::table('ccr_questionnaire_versions')
            ->where('area_code', $version->area_code)->distinct()->count('catalog_code');
        $questionCount = DB::table('ccr_questionnaire_questions')
            ->where('questionnaire_version_id', $version->id)->count();
        $evidence = DB::table('ccr_questionnaire_source_evidence')
            ->where('questionnaire_version_id', $version->id)
            ->select('document_identifier', 'document_revision', 'status', 'recorded_by_user_id',
                'submitted_by_user_id', 'reviewer_user_id', 'reviewed_by_user_id', 'submitted_at', 'reviewed_at')
            ->get();
        $matched = 0;
        $mismatched = 0;
        foreach ($evidence as $row) {
            $matches = trim((string) $row->document_identifier) === trim((string) $version->source_reference)
                && trim((string) $row->document_revision) === trim((string) $version->source_revision);
            if (!$matches) { ++$mismatched; continue; }
            if ($row->status !== 'verified') continue;
            if ($row->recorded_by_user_id === null || $row->submitted_by_user_id === null || $row->reviewer_user_id === null
                || $row->reviewed_by_user_id === null || $row->submitted_at === null || $row->reviewed_at === null) continue;
            if ((int) $row->reviewer_user_id !== (int) $row->reviewed_by_user_id
                || (int) $row->reviewer_user_id === (int) $row->recorded_by_user_id
                || (int) $row->reviewer_user_id === (int) $row->submitted_by_user_id
                || strtotime((string) $row->reviewed_at) < strtotime((string) $row->submitted_at)) continue;
            ++$matched;
        }
        $independentReview = $version->status === 'reviewed'
            && $version->created_by_user_id !== null && $version->submitted_by_user_id !== null
            && $version->reviewer_user_id !== null && $version->reviewed_by_user_id !== null
            && (int) $version->reviewer_user_id === (int) $version->reviewed_by_user_id
            && (int) $version->reviewer_user_id !== (int) $version->created_by_user_id
            && (int) $version->reviewer_user_id !== (int) $version->submitted_by_user_id
            && $version->submitted_at !== null && $version->reviewed_at !== null
            && strtotime((string) $version->reviewed_at) >= strtotime((string) $version->submitted_at)
            && mb_strlen(trim((string) $version->review_comment)) >= 15;
        $audits = DB::table('audit_logs')->where('entity_type', 'ccr_questionnaire_version')
            ->where('entity_id', $versionId)->whereIn('action', [
                'ccr.questionnaire.draft_created','ccr.questionnaire.submitted','ccr.questionnaire.technical_review',
            ])->select('action', DB::raw('COUNT(*) as total'))->groupBy('action')->pluck('total','action');
        $auditOK = (int) ($audits['ccr.questionnaire.draft_created'] ?? 0) === 1
            && (int) ($audits['ccr.questionnaire.submitted'] ?? 0) === 1
            && (int) ($audits['ccr.questionnaire.technical_review'] ?? 0) === 1;

        $checks = [
            ['code'=>'SOURCE_REFERENCE_REVISION','label'=>'Source identifier and revision recorded','owner'=>'Document Control / QA','evidence'=>'Controlled source register and revision reconciliation','passed'=>trim((string)$version->source_reference)!=='' && trim((string)$version->source_revision)!==''],
            ['code'=>'TECHNICAL_REVIEW','label'=>'Independent questionnaire technical review','owner'=>'Independent QA reviewer','evidence'=>'Recorded reviewer, rationale and chronology','passed'=>$independentReview],
            ['code'=>'AUDIT_PROVENANCE','label'=>'Creation, submission and review audit events','owner'=>'System Administrator / QA','evidence'=>'Event trace and actor verification','passed'=>$auditOK],
            ['code'=>'SOURCE_EVIDENCE_METADATA','label'=>'Matching independently reviewed source evidence metadata','owner'=>'Independent QA reviewer','evidence'=>'Metadata review, not external document authenticity','passed'=>$matched>0],
            ['code'=>'REVISION_CONSISTENCY','label'=>'No conflicting evidence revision','owner'=>'Document Control','evidence'=>'Source identifier/revision comparison','passed'=>$mismatched===0],
            ['code'=>'LATEST_VERSION','label'=>'Candidate is latest version in its catalog family','owner'=>'Questionnaire custodian','evidence'=>'Controlled version lineage','passed'=>$latest !== null && (int)$latest->id===$versionId],
            ['code'=>'UNAMBIGUOUS_AREA_CATALOG','label'=>'One candidate catalog family in selected impact area','owner'=>'Questionnaire custodian','evidence'=>'Approved catalog family selection policy','passed'=>$families===1],
            ['code'=>'QUESTION_CONTENT_PRESENT','label'=>'Candidate version has question records','owner'=>'Questionnaire custodian','evidence'=>'Versioned question inventory','passed'=>$questionCount>0],
            ['code'=>'SOURCE_RIGHTS','label'=>'Source licensing and permitted usage scope','owner'=>'Legal / Document Control','evidence'=>'Client-approved licensed-access record','passed'=>false],
            ['code'=>'COMPANY_RELEASE_AUTHORITY','label'=>'Company signatory approval and questionnaire release','owner'=>'Authorized company signatory / QA','evidence'=>'Approved release policy, genuine approval decision and signed records','passed'=>false],
            ['code'=>'SME_USE_SCOPE','label'=>'Approved audience, device and SME-use scope','owner'=>'QA / Process Owner','evidence'=>'Approved purpose and distribution/access rules','passed'=>false],
            ['code'=>'IMMUTABLE_ASSIGNMENT_BINDING','label'=>'Approved version-to-assignment binding','owner'=>'Authorized Process Owner','evidence'=>'Audited immutable binding after formal release','passed'=>false],
        ];
        foreach ($checks as &$check) {
            $check['status'] = $check['passed'] ? 'RECORDED_METADATA_ONLY' : 'BLOCKED';
            unset($check['passed']);
        }
        unset($check);
        return [
            'version'=>$version,
            'latest_version'=>$latest?->version,
            'catalog_families_in_area'=>$families,
            'question_count'=>$questionCount,
            'matching_reviewed_metadata'=>$matched,
            'mismatched_references'=>$mismatched,
            'checks'=>$checks,
            'status'=>'NOT_RELEASED',
            'approval_status'=>'NOT_CONFIGURED',
            'sme_binding_allowed'=>false,
            'ai_generation_allowed'=>false,
            'write_performed'=>false,
        ];
    }
}
