<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Site identity
    |--------------------------------------------------------------------------
    | Used for Organization schema, the brand-consistency check and llms.txt.
    | "viewport" and "sitemap" tell the SEO analyzer what it cannot see from a
    | content fragment alone: true = present, false = missing, null = unknown
    | (partial credit). Analyzing a live URL (triomize:audit) detects both.
    */
    'site' => [
        'url' => env('TRIOMIZE_SITE_URL'),          // defaults to config('app.url')
        'name' => env('TRIOMIZE_SITE_NAME'),        // defaults to config('app.name')
        'brand_name' => env('TRIOMIZE_BRAND_NAME'), // enables Organization schema + brand check
        'description' => env('TRIOMIZE_SITE_DESCRIPTION'),
        'logo_url' => env('TRIOMIZE_LOGO_URL'),
        'viewport' => true,
        'sitemap' => null,
    ],

    /*
    |--------------------------------------------------------------------------
    | Checks
    |--------------------------------------------------------------------------
    | matrices: which of seo / aeo / geo run by default.
    | disabled: individual check keys to switch off, for example
    | ['seo_toc', 'geo_quotation_patterns']. A matrix score is rescaled to 100
    | over the checks that remain.
    */
    'checks' => [
        'matrices' => ['seo', 'aeo', 'geo'],
        'disabled' => [],
    ],

    /*
    | Grade thresholds used by the Blade score panel and MatrixResult::grade().
    */
    'thresholds' => [
        'good' => 75,
        'average' => 50,
    ],

    /*
    |--------------------------------------------------------------------------
    | Model field mapping
    |--------------------------------------------------------------------------
    | The HasTriomize trait finds common column names automatically (title,
    | content/body, excerpt, slug, author ...). Override per model class:
    |
    |   App\Models\Post::class => [
    |       'content' => 'body_html',
    |       'content_format' => 'markdown',     // html (default) or markdown
    |       'title' => 'headline',
    |       'meta_description' => 'seo_description',
    |       'author' => 'author',               // relation name, or null
    |       'author_map' => ['bio' => 'about', 'url' => 'website'],
    |       'image' => 'cover_url',
    |   ],
    */
    'models' => [],

    /*
    |--------------------------------------------------------------------------
    | Schema.org JSON-LD (@triomizeSchema($model) / Triomize::schemaFor($model))
    |--------------------------------------------------------------------------
    */
    'schema' => [
        'organization' => true,
        'article' => true,
        'author' => true,
        'faq' => true,
        'cache_ttl' => 3600,   // seconds; 0 = rebuild on every page view
    ],

    /*
    |--------------------------------------------------------------------------
    | llms.txt
    |--------------------------------------------------------------------------
    | Served at /{route}. Sections are built from Eloquent models that use the
    | HasTriomize trait. "scope" is an optional local query scope name, for
    | example 'published'. "static" entries are listed as written.
    */
    'llms' => [
        'enabled' => true,
        'route' => 'llms.txt',
        'cache_ttl' => 3600,
        'auto_flush' => true,
        'title' => null,
        'description' => null,
        'preamble' => null,
        'sections' => [
            // ['title' => 'Articles', 'model' => App\Models\Post::class, 'scope' => 'published', 'limit' => 50, 'order_by' => 'updated_at', 'direction' => 'desc'],
        ],
        'static' => [
            // 'Docs' => [['title' => 'Getting started', 'url' => 'https://example.com/docs', 'description' => 'How to begin']],
        ],
        'rules' => [
            'max_summary_words' => 30,
            'include_dates' => true,
            'include_authors' => true,
            'exclude_noindex' => true,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | robots.txt
    |--------------------------------------------------------------------------
    | source: where the GEO analyzer reads robots.txt from.
    |   file   public/robots.txt (default, no network, no cost)
    |   url    fetch {site.url}/robots.txt over HTTP and cache it
    |   inline use the "inline" string below
    | serve: when true, Triomize serves /robots.txt itself from the rules below.
    | Leave it false if you keep a public/robots.txt file.
    */
    'robots' => [
        'source' => 'file',
        'inline' => null,
        'cache_ttl' => 900,
        'serve' => false,
        'rules' => [
            'allow_ai_crawlers' => ['GPTBot', 'OAI-SearchBot', 'ChatGPT-User', 'ClaudeBot', 'Claude-User', 'Claude-SearchBot', 'PerplexityBot', 'Perplexity-User', 'Google-Extended'],
            'disallow_ai_crawlers' => [],
            'disallow_paths' => [],
            'sitemap' => null,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | IndexNow
    |--------------------------------------------------------------------------
    | Generate a key with: php artisan triomize:indexnow --generate-key
    | The key file is served at /{key}.txt automatically.
    | auto_submit pings IndexNow (queued) when a HasTriomize model is saved.
    */
    'indexnow' => [
        'enabled' => env('TRIOMIZE_INDEXNOW_ENABLED', false),
        'key' => env('TRIOMIZE_INDEXNOW_KEY'),
        'endpoint' => 'https://api.indexnow.org/indexnow',
        'auto_submit' => false,
        'queue' => null,
        'timeout' => 10,
    ],

    /*
    |--------------------------------------------------------------------------
    | HTTP (URL audits)
    |--------------------------------------------------------------------------
    */
    'http' => [
        'user_agent' => 'TriomizeBot/1.0 (+https://triomize.com/bot)',
        'timeout' => 15,
        'block_private_hosts' => true,   // SSRF guard for Triomize::audit(); the Artisan command is exempt
    ],

    /*
    |--------------------------------------------------------------------------
    | Storage
    |--------------------------------------------------------------------------
    */
    'database' => [
        'table' => 'triomize_analyses',
        'connection' => null,
        // true = run the package migration straight from vendor/ (no publish step).
        // Leave false if you publish it with: php artisan vendor:publish --tag=triomize-migrations
        'auto_migrate' => false,
    ],

    /*
    |--------------------------------------------------------------------------
    | Routes
    |--------------------------------------------------------------------------
    | Set enabled=false to register none of the package routes.
    */
    'routes' => [
        'enabled' => true,
        'middleware' => [],
    ],

    /*
    |--------------------------------------------------------------------------
    | Blade score panel
    |--------------------------------------------------------------------------
    | reanalyze: adds a "Re-analyze" button that POSTs to a package route.
    | Only models listed in "models" (alias => class) can be analyzed through it.
    | Protect it with middleware and, optionally, a Gate ability that receives
    | the model. "authorize" is REQUIRED (e.g. 'update'): without it the endpoint
    | answers 403, so a plain logged-in user can never re-score arbitrary records.
    */
    'ui' => [
        'csp_nonce' => null,
        'reanalyze' => [
            'enabled' => false,
            'route' => 'triomize/analyze',
            'middleware' => ['web', 'auth'],
            'authorize' => null,   // required when enabled, e.g. 'update'
            'models' => [
                // 'post' => App\Models\Post::class,
            ],
        ],
    ],

];
