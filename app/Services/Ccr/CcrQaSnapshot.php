<?php

namespace App\Services\Ccr;

use Illuminate\Support\Facades\DB;

/** Fingerprints inputs used by preliminary QA intake, without storing confidential document contents. */
final class CcrQaSnapshot
{
    public function hash(int $ccrId): string
    {
        $tables = [
            ['change_control_records', 'id', 'id'],
            ['ccr_products', 'change_control_record_id', 'id'],
            ['ccr_impact_decisions', 'change_control_record_id', 'id'],
            ['ccr_sme_assignments', 'change_control_record_id', 'id'],
            ['ccr_regulatory_market_screenings', 'change_control_record_id', 'id'],
            ['ccr_actions', 'change_control_record_id', 'id'],
            ['ccr_document_impacts', 'change_control_record_id', 'id'],
            ['ccr_evidence_references', 'change_control_record_id', 'id'],
        ];
        $snapshot = [];
        foreach ($tables as [$table, $column, $order]) {
            $snapshot[$table] = DB::table($table)->where($column, $ccrId)->orderBy($order)->get()->toArray();
        }
        $ids = fn(string $table, string $key) => DB::table($table)->where('change_control_record_id', $ccrId)->pluck($key)->all();
        $assignmentIds = $ids('ccr_sme_assignments', 'id');
        $screenIds = $ids('ccr_regulatory_market_screenings', 'id');
        $actionIds = $ids('ccr_actions', 'id');
        $linkedProducts = $ids('ccr_products', 'product_id');
        $nested = [
            ['ccr_sme_responses','ccr_sme_assignment_id',$assignmentIds],
            ['ccr_regulatory_market_sources','ccr_regulatory_market_screening_id',$screenIds],
            ['ccr_regulatory_drafts','screening_id',$screenIds],
            ['ccr_action_evidence_reviews','action_id',$actionIds],
            ['product_registrations','product_id',$linkedProducts],
        ];
        foreach ($nested as [$table, $column, $values]) {
            $snapshot[$table] = $values ? DB::table($table)->whereIn($column, $values)->orderBy('id')->get()->toArray() : [];
        }
        return hash('sha256', json_encode($snapshot, JSON_THROW_ON_ERROR));
    }
}
