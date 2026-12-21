<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| felt configuration
|--------------------------------------------------------------------------
|
| Every external service is optional. When its keys are missing, felt binds
| a deterministic fake so the whole pipeline still runs (and is labelled as
| running on fakes in the UI).
|
*/

return [

    'version' => '0.5.0',

    'spec_schema_version' => '4.0.0',

    'brand' => [
        // Source repository and the team behind felt, linked from the landing page and the app footer.
        'github_url' => 'https://github.com/vidual-labs/felt',
        'vidual_url' => 'https://vidual.org',
    ],

    /*
    | Public landing page at "/". Guests see a short product page with a "Sign in" link; signed-in
    | operators always go straight to their clients. Set FELT_LANDING_ENABLED=false to send "/" to
    | the login form instead (the behaviour before the landing page existed).
    */
    'landing' => [
        'enabled' => (bool) env('FELT_LANDING_ENABLED', true),
    ],

    /*
    | Lifetime of new API tokens in days; 0 means they never expire. Expired tokens are rejected and
    | pruned by the scheduler.
    */
    'api_token_days' => (int) env('FELT_API_TOKEN_DAYS', 180),

    /*
    | Reverse proxies whose X-Forwarded-* headers are trusted: empty (default) trusts none, "*" trusts
    | any, or a comma-separated list of addresses / CIDR ranges. Set it when TLS ends in front of felt
    | (Cloudflare Tunnel, Caddy, nginx) so felt builds https:// links. With "*", publish the app port
    | on 127.0.0.1 only, so nothing but the proxy can reach felt and set those headers.
    */
    'trusted_proxies' => env('FELT_TRUSTED_PROXIES'),

    'admin' => [
        'name' => env('FELT_ADMIN_NAME', 'Agency'),
        'email' => env('FELT_ADMIN_EMAIL'),
        'password' => env('FELT_ADMIN_PASSWORD'),
    ],

    /*
    | Force fakes for every connector, regardless of configured keys.
    */
    'fake_connectors' => (bool) env('FELT_FAKE_CONNECTORS', false),

    'llm' => [
        // Driver for public data: "cloud" (Anthropic) or "local". Confidential data always goes local.
        'public_driver' => env('FELT_LLM_PUBLIC_DRIVER', 'cloud'),

        // Retries when the model returns JSON that does not match the expected schema.
        'structured_retries' => (int) env('FELT_LLM_STRUCTURED_RETRIES', 2),

        // Use the deterministic fake model for everything (demo, tests).
        'fake' => (bool) env('FELT_LLM_FAKE', false),

        'cloud' => [
            'api_key' => env('ANTHROPIC_API_KEY'),
            'model' => env('ANTHROPIC_MODEL', 'claude-opus-5-5'),
            'effort' => env('ANTHROPIC_EFFORT', 'high'),
            'max_tokens' => (int) env('ANTHROPIC_MAX_TOKENS', 16000),
            'web_search_max_uses' => (int) env('ANTHROPIC_WEB_SEARCH_MAX_USES', 8),
            'timeout' => (float) env('ANTHROPIC_TIMEOUT', 600),
        ],

        'local' => [
            // OpenAI-compatible endpoint, e.g. a llama.cpp server: http://llm:8080/v1
            'base_url' => env('LOCAL_LLM_BASE_URL'),
            'api_key' => env('LOCAL_LLM_API_KEY'),
            'model' => env('LOCAL_LLM_MODEL', 'local-model'),
            'max_tokens' => (int) env('LOCAL_LLM_MAX_TOKENS', 4096),
            'timeout' => (int) env('LOCAL_LLM_TIMEOUT', 300),
        ],
    ],

    'meta' => [
        'access_token' => env('META_ACCESS_TOKEN'),
        'ad_account_id' => env('META_AD_ACCOUNT_ID'), // without the "act_" prefix
        'graph_version' => env('META_GRAPH_VERSION', 'v27.0'),
        'ad_library_countries' => array_filter(explode(',', (string) env('META_AD_LIBRARY_COUNTRIES', 'DE,AT,CH'))),
    ],

    'google_ads' => [
        'developer_token' => env('GOOGLE_ADS_DEVELOPER_TOKEN'),
        'client_id' => env('GOOGLE_ADS_CLIENT_ID'),
        'client_secret' => env('GOOGLE_ADS_CLIENT_SECRET'),
        'refresh_token' => env('GOOGLE_ADS_REFRESH_TOKEN'),
        'customer_id' => env('GOOGLE_ADS_CUSTOMER_ID'), // digits only
        'login_customer_id' => env('GOOGLE_ADS_LOGIN_CUSTOMER_ID'), // manager account, optional
        'api_version' => env('GOOGLE_ADS_API_VERSION', 'v26'),
        'currency' => env('GOOGLE_ADS_CURRENCY', 'EUR'),
    ],

    'google_places' => [
        'api_key' => env('GOOGLE_PLACES_API_KEY'),
    ],

    // LinkedIn Marketing API (Advertising API access, r_ads scope). Either a fixed access token or
    // client id + secret + refresh token; LINKEDIN_API_VERSION must be an active monthly version (YYYYMM).
    'linkedin' => [
        'access_token' => env('LINKEDIN_ACCESS_TOKEN'),
        'client_id' => env('LINKEDIN_CLIENT_ID'),
        'client_secret' => env('LINKEDIN_CLIENT_SECRET'),
        'refresh_token' => env('LINKEDIN_REFRESH_TOKEN'),
        'api_version' => env('LINKEDIN_API_VERSION', '202611'),
    ],

    // TikTok API for Business (Marketing API v1.3): a long-lived access token of an app authorised for the
    // advertiser, and the advertiser id.
    'tiktok' => [
        'access_token' => env('TIKTOK_ACCESS_TOKEN'),
        'advertiser_id' => env('TIKTOK_ADVERTISER_ID'),
    ],

    'crawler' => [
        'max_pages' => (int) env('FELT_CRAWLER_MAX_PAGES', 8),
        'timeout' => (int) env('FELT_CRAWLER_TIMEOUT', 15),
        'user_agent' => env('FELT_CRAWLER_USER_AGENT', 'feltbot/0.1 (+market research)'),
    ],

    /*
    | Reach thresholds (Meta reach estimate, upper bound) by project reach.
    */
    'reach_thresholds' => [
        'hyperlocal' => ['min' => 5_000, 'max' => 500_000],
        'regional' => ['min' => 20_000, 'max' => 3_000_000],
        'national' => ['min' => 100_000, 'max' => 25_000_000],
        'dach' => ['min' => 100_000, 'max' => 35_000_000],
        'international' => ['min' => 250_000, 'max' => 150_000_000],
    ],

    /*
    | LinkedIn audience size (audience counts, total members) by project reach. LinkedIn refuses to run
    | campaigns below 300 members; below the minimum here delivery and learning are poor.
    */
    'linkedin_audience_thresholds' => [
        'hyperlocal' => ['min' => 1_000, 'max' => 300_000],
        'regional' => ['min' => 5_000, 'max' => 1_500_000],
        'national' => ['min' => 20_000, 'max' => 8_000_000],
        'dach' => ['min' => 20_000, 'max' => 10_000_000],
        'international' => ['min' => 50_000, 'max' => 60_000_000],
    ],

    'linkedin_min_audience' => 300,

    /*
    | TikTok audience size (upper bound of the estimate, users 18+) by project reach. TikTok's user base in
    | DACH is smaller than Meta's, so the ranges are lower than reach_thresholds.
    */
    'tiktok_audience_thresholds' => [
        'hyperlocal' => ['min' => 5_000, 'max' => 400_000],
        'regional' => ['min' => 20_000, 'max' => 2_000_000],
        'national' => ['min' => 80_000, 'max' => 15_000_000],
        'dach' => ['min' => 80_000, 'max' => 20_000_000],
        'international' => ['min' => 200_000, 'max' => 100_000_000],
    ],

    'min_monthly_search_volume' => (int) env('FELT_MIN_MONTHLY_SEARCH_VOLUME', 200),

    'lookalike_min_seed_size' => 1_000,

    /*
    | Smallest customer list each platform will serve ads to (matched people, so upload more rows than this):
    | Meta 100, Google Customer Match 100, LinkedIn Matched Audiences 300, TikTok customer file 1,000.
    */
    'customer_list_min_sizes' => [
        'meta' => 100,
        'google' => 100,
        'linkedin' => 300,
        'tiktok' => 1_000,
    ],

    // Jaccard similarity of two personas' targeting above which an overlap warning is raised.
    'overlap_threshold' => 0.5,
];
