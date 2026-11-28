<?php

namespace App\Services\Ccr;

use Illuminate\Support\Facades\DB;

/** CCR6A: read-only preliminary assessment completeness; NEVER approval or release authorization. */
final class CcrApprovalReadiness
{
    public function inspect(int $ccrId): array
    {
        $ccr = DB::table('change_control_records')->where('id', $ccrId)->first();
        abort_if(!$ccr, 404);
        $sections = [];
        $decisions = DB::table('ccr_impact_decisions')->where('change_control_record_id', $ccrId)->get()->keyBy('area_code');
        $impactIssues = [];
        foreach (ImpactAreaCatalog::AREAS as $code => $label) {
            $row = $decisions->get($code);
            if (!$row || !in_array($row->decision, ['selected', 'not_selected'], true)) {
                $impactIssues[] = "Impact decision missing: {$label}.";
            }
        }
        if ($decisions->whereNotIn('area_code', array_keys(ImpactAreaCatalog::AREAS))->isNotEmpty()) {
            $impactIssues[] = 'Unexpected impact area decision requires review.';
        }
        $sections[] = ['title' => '16-area characterization', 'issues' => $impactIssues];

        $assignments = DB::table('ccr_sme_assignments')->where('change_control_record_id', $ccrId)->get()->keyBy('area_code');
        $smeIssues = [];
        foreach ($decisions as $code => $decision) {
            if ($decision->decision !== 'selected') continue;
            $name = ImpactAreaCatalog::AREAS[$code] ?? $code;
            $assignment = $assignments->get($code);
            if (!$assignment) { $smeIssues[] = "SME not assigned: {$name}."; continue; }
            if ($assignment->status !== 'reviewed') {
                $smeIssues[] = "Independent SME review incomplete: {$name} ({$assignment->status}).";
                continue;
            }
            $response = DB::table('ccr_sme_responses')->where('ccr_sme_assignment_id', $assignment->id)->first();
            if (!$response || !in_array($response->impact_conclusion, ['potential_impact','no_impact'], true)) {
                $smeIssues[] = "SME conclusion unresolved: {$name}.";
            }
        }
        $sections[] = ['title' => 'Selected-area SME review', 'issues' => $smeIssues];

        $registryIds = DB::table('ccr_products as cp')
            ->join('product_registrations as pr', 'pr.product_id', '=', 'cp.product_id')
            ->where('cp.change_control_record_id', $ccrId)->pluck('pr.id')->map(fn ($id) => (int)$id)->unique()->sort()->values()->all();
        $markets = DB::table('ccr_regulatory_market_screenings')->where('change_control_record_id', $ccrId)->get();
        $marketIssues = [];
        if (DB::table('ccr_products')->where('change_control_record_id', $ccrId)->count() === 0) {
            $marketIssues[] = 'No linked products; market coverage cannot be established.';
        }
        if (!$registryIds) $marketIssues[] = 'Linked products have no known registrations; market coverage requires documented resolution.';
        $sources = DB::table('ccr_regulatory_market_sources as ms')
            ->join('ccr_regulatory_market_screenings as s', 's.id', '=', 'ms.ccr_regulatory_market_screening_id')
            ->where('s.change_control_record_id', $ccrId)
            ->select('ms.*', 's.country_id')->get();
        $snapIds = $sources->pluck('product_registration_id')->map(fn($v)=>(int)$v)->unique()->sort()->values()->all();
        if (array_diff($registryIds, $snapIds)) $marketIssues[] = 'New product registrations have not been included in the regulatory screening snapshot.';
        if (array_diff($snapIds, $registryIds)) $marketIssues[] = 'Screening contains a registration no longer linked to a current CCR product registration.';
        if ($markets->isEmpty()) $marketIssues[] = 'No mandatory country regulatory screening records initialized.';
        $current = DB::table('product_registrations')->whereIn('id', $registryIds)->get(['id','registration_status','country_id'])->keyBy('id');
        foreach ($sources as $source) {
            $now = $current->get($source->product_registration_id);
            if (!$now || $now->registration_status !== $source->source_registration_status || (int)$now->country_id !== (int)$source->country_id) {
                $marketIssues[] = "Registration #{$source->product_registration_id} has changed since screening snapshot; reassessment required.";
            }
            if ($source->source_registration_status !== 'active') {
                $marketIssues[] = "Registration #{$source->product_registration_id} is not verified active ({$source->source_registration_status}).";
            }
        }
        foreach ($markets as $market) {
            if (!$sources->contains('ccr_regulatory_market_screening_id', $market->id)) {
                $marketIssues[] = "Market screening #{$market->id} has no registration source snapshot.";
            }
            $draft = DB::table('ccr_regulatory_drafts')->where('screening_id', $market->id)->first();
            $country = DB::table('countries')->where('id', $market->country_id)->value('name') ?? "Country #{$market->country_id}";
            if (!$draft || $draft->status !== 'reviewed') {
                $marketIssues[] = "Independent regulatory review incomplete: {$country}.";
            } else {
                if ($draft->jurisdiction_route === 'unresolved' || $market->jurisdiction_hint === 'uk_jurisdiction_review')
                    $marketIssues[] = "Jurisdiction unresolved: {$country}.";
                if (!$draft->preliminary_outcome || $draft->preliminary_outcome === 'additional_information_required')
                    $marketIssues[] = "Regulatory questions unresolved: {$country}.";
            }
            if ($market->status !== 'pending_regulatory_screening')
                $marketIssues[] = "Unexpected screening state for {$country}; review required.";
        }
        $sections[] = ['title' => 'Mandatory market regulatory screening', 'issues' => array_values(array_unique($marketIssues))];

        $actions = DB::table('ccr_actions')->where('change_control_record_id', $ccrId)->get();
        $actionIssues=[];
        if ($actions->isEmpty()) $actionIssues[] = 'No proposed actions documented; confirm whether an explicit no-action justification is needed.';
        foreach ($actions as $action) {
            if ($action->status !== 'proposed') $actionIssues[] = "Action #{$action->id} has an unexpected state requiring review.";
            $evidence = DB::table('ccr_action_evidence_reviews')->where('action_id', $action->id)->first();
            if (!$evidence || $evidence->status !== 'reviewed') $actionIssues[] = "Action #{$action->id} preparation evidence has not received independent review.";
            if ($action->depends_on_action_id) {
                $dep = $actions->firstWhere('id', $action->depends_on_action_id);
                if (!$dep) $actionIssues[] = "Action #{$action->id} has a missing/cross-CCR dependency.";
                elseif ((int)$dep->id >= (int)$action->id) $actionIssues[] = "Action #{$action->id} dependency order requires review.";
            }
        }
        $sections[] = ['title' => 'Proposed action preparation', 'issues' => $actionIssues];

        $docs = DB::table('ccr_document_impacts')->where('change_control_record_id', $ccrId)->get();
        $documentIssues=[];
        foreach ($docs as $doc) {
            if ($doc->status !== 'confirmed') $documentIssues[] = "Document impact not resolved: {$doc->document_identifier} ({$doc->document_revision}).";
        }
        $sections[]=['title'=>'Affected document classification','issues'=>$documentIssues];

        $blockerCount = array_sum(array_map(fn($section)=>count($section['issues']), $sections));
        return [
            'sections'=>$sections, 'blocker_count'=>$blockerCount,
            'counts'=>['areas'=>count($decisions),'selected'=>$decisions->where('decision','selected')->count(),
                'markets'=>$markets->count(),'actions'=>$actions->count(),'documents'=>$docs->count()],
            'warnings'=>[
                'This is a preliminary assessment-completeness preview only, not an approved SOP/QA/CRB readiness decision.',
                'Evidence references are metadata, not independently authenticated documents or approved controlled revisions.',
                'Reviewed action evidence does not authorize action execution or indicate action completion.',
                'Regulatory review does not itself prove notified-body/authority decisions, filing completion, market authorization or release.',
            ],
        ];
    }
}
