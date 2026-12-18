<?php

// CCR10: disabled-by-default synthetic-only demonstration. Never check real API keys into Git.
return [
    'mode' => env('CCR_AI_MODE', 'simulated'),
    'external_enabled' => env('CCR_AI_EXTERNAL_ENABLED', false),
    'synthetic_only' => env('CCR_AI_SYNTHETIC_ONLY', true),
    'external_processing_authorized' => env('CCR_AI_EXTERNAL_PROCESSING_AUTHORIZED', false),
    'api_key' => env('CCR_AI_API_KEY', ''),
    'model' => env('CCR_AI_MODEL', ''),
];
