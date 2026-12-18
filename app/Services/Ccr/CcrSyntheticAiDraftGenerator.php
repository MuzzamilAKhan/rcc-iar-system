<?php

namespace App\Services\Ccr;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * CCR10 synthetic evaluation only. Neither CCR/SME data nor KB content is sent to a provider.
 * No verified sources means generated text can NEVER claim evidence-based conclusions.
 */
final class CcrSyntheticAiDraftGenerator
{
    public function generate(string $areaCode): array
    {
        abort_unless(array_key_exists($areaCode, ImpactAreaCatalog::AREAS), 422);
        if (config('ccr_ai.mode', 'simulated') !== 'openai_synthetic') {
            return [
                'mode' => 'simulated', 'model' => 'DETERMINISTIC_SIMULATOR',
                'answer' => 'uncertain', 'conclusion' => 'further_assessment',
                'rationale' => 'Synthetic demonstration only. A hypothetical '.ImpactAreaCatalog::AREAS[$areaCode].' change requires human evaluation; no controlled source or regulatory evidence was retrieved. Conclusions are unsupported until independently substantiated.',
                'actions' => 'Request controlled source evidence; verify applicability and risks; document independent human assessment.',
            ];
        }
        // Strict opt-in: local only, explicit operator-controlled environment flags.
        if (!app()->environment('local') || !config('ccr_ai.external_enabled') || !config('ccr_ai.synthetic_only')
            || !config('ccr_ai.external_processing_authorized')) {
            throw new RuntimeException('External AI processing is disabled by the local authorization gate.');
        }
        $key = (string) config('ccr_ai.api_key');
        $model = (string) config('ccr_ai.model');
        if ($key === '' || $model === '') {
            throw new RuntimeException('External AI provider credentials/model are not configured.');
        }
        // Fixed synthetic-only prompt. Do not interpolate CCR titles, real documents, user content or SME responses.
        $prompt = 'SYNTHETIC SOFTWARE TEST, NO REAL PATIENT/DEVICE/COMPANY DATA. Impact area: '.ImpactAreaCatalog::AREAS[$areaCode].'. '
            .'Hypothetical change: substitute a fictional component from Vendor Alpha to Vendor Beta. '
            .'Produce a cautious non-authoritative draft. No supplied evidence or references exist. '
            .'Return ONLY a JSON object with keys answer, conclusion, rationale, actions. '
            .'answer must be "uncertain", conclusion must be "further_assessment". '
            .'rationale must explicitly say no verified evidence or citations exist. '
            .'actions must be a semicolon-separated short list. Do not invent regulations, document IDs, citations, or approvals.';
        $response = Http::withToken($key)->acceptJson()->timeout(20)->post('https://api.openai.com/v1/responses', [
            'model' => $model, 'store' => false, 'max_output_tokens' => 500,
            'instructions' => 'You are a sandbox-only assessment drafting helper. Never suggest a conclusion is approved, validated, or substantiated. Strict JSON only.',
            'input' => $prompt,
        ]);
        if (!$response->successful()) {
            throw new RuntimeException('Synthetic provider request failed (HTTP '.$response->status().').');
        }
        $pieces = [];
        foreach ((array) $response->json('output', []) as $item) {
            foreach ((array) ($item['content'] ?? []) as $part) {
                if (($part['type'] ?? '') === 'output_text') $pieces[] = (string) ($part['text'] ?? '');
            }
        }
        $raw = trim(implode("\n", $pieces));
        $raw = preg_replace('/^```(?:json)?\s*|\s*```$/i', '', $raw);
        $obj = json_decode((string)$raw, true);
        if (!is_array($obj) || ($obj['answer'] ?? null) !== 'uncertain' || ($obj['conclusion'] ?? null) !== 'further_assessment'
            || !is_string($obj['rationale'] ?? null) || !is_string($obj['actions'] ?? null)
            || mb_strlen($obj['rationale']) < 30 || mb_strlen($obj['rationale']) > 2500
            || mb_strlen($obj['actions']) < 10 || mb_strlen($obj['actions']) > 2500) {
            throw new RuntimeException('Provider response failed strict synthetic safety validation.');
        }
        return [
            'mode' => 'openai_synthetic', 'model' => $model,
            'answer' => 'uncertain', 'conclusion' => 'further_assessment',
            'rationale' => $obj['rationale'], 'actions' => $obj['actions'],
        ];
    }
}
