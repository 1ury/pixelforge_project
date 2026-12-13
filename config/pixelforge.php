<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Pixelforge API
    |--------------------------------------------------------------------------
    |
    | Use one API key per environment: each key has its own webhook URL and
    | signing secret, and GET /v1/usage reports each key separately.
    |
    */

    'base_url' => env('PIXELFORGE_BASE_URL', 'https://pixelforge.promptedit.dev/v1'),

    'api_key' => env('PIXELFORGE_API_KEY'),

    'webhook_secret' => env('PIXELFORGE_WEBHOOK_SECRET'),

    // Seconds a webhook signature timestamp may differ from our clock.
    'webhook_tolerance' => (int) env('PIXELFORGE_WEBHOOK_TOLERANCE', 300),

    'timeout' => (int) env('PIXELFORGE_TIMEOUT', 15),

    /*
    |--------------------------------------------------------------------------
    | Billing
    |--------------------------------------------------------------------------
    */

    // What users pay on top of Pixelforge's cost, in percent.
    'markup_percent' => (int) env('PIXELFORGE_MARKUP_PERCENT', 25),

    // Credits (USD) given to every new account so it can try the product.
    'signup_bonus_usd' => env('SIGNUP_BONUS_USD', '2.00'),

    // Fake "Buy credits" packs, in whole USD.
    'credit_packs' => [5, 10, 25],

    /*
    |--------------------------------------------------------------------------
    | Submission retries
    |--------------------------------------------------------------------------
    */

    // Pixelforge's per-account limit on queued + processing generations.
    'max_concurrent_generations' => (int) env('PIXELFORGE_MAX_CONCURRENT', 3),

    // How long a generation may wait for a free concurrency slot before we give up.
    'submit_deadline_minutes' => 15,

    // Transient failures (overloaded, server or network errors) tolerated per generation.
    'max_transient_failures' => 5,

    /*
    |--------------------------------------------------------------------------
    | Fallback pricing
    |--------------------------------------------------------------------------
    |
    | Used for up-front estimates only when GET /v1/pricing is unreachable.
    | Actual costs always use the rates returned on each generation.
    |
    */

    'fallback_pricing' => [
        'rates' => [
            'input_text_tokens' => '5.00',
            'input_image_tokens' => '10.00',
            'output_tokens' => '40.00',
            'reasoning_tokens' => '12.50',
        ],
        'tokens' => [
            'characters_per_text_token' => 4,
            'text_token_variance' => 0.15,
            'per_reference_image' => 765,
            'output' => [
                'low' => ['1024x1024' => 280, '1536x1024' => 420, '1024x1536' => 420],
                'medium' => ['1024x1024' => 1100, '1536x1024' => 1650, '1024x1536' => 1650],
                'high' => ['1024x1024' => 4300, '1536x1024' => 6450, '1024x1536' => 6450],
            ],
            'reasoning' => [
                'low' => ['min' => 0, 'max' => 500],
                'medium' => ['min' => 200, 'max' => 2000],
                'high' => ['min' => 1000, 'max' => 8000],
            ],
        ],
    ],

];
