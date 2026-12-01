<?php

declare(strict_types=1);

namespace Triomize\LaravelSeo;

use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Database\Eloquent\Model;
use Triomize\LaravelSeo\Generators\IndexNowClient;
use Triomize\LaravelSeo\Generators\LlmsTxtGenerator;
use Triomize\LaravelSeo\Generators\RobotsTxtGenerator;
use Triomize\LaravelSeo\Generators\SchemaGenerator;
use Triomize\LaravelSeo\Models\Analysis;
use Triomize\LaravelSeo\Support\AnalysisContext;
use Triomize\LaravelSeo\Support\ModelContextBuilder;
use Triomize\LaravelSeo\Support\Report;
use Triomize\LaravelSeo\Support\RobotsSource;
use Triomize\LaravelSeo\Support\Text;
use Triomize\LaravelSeo\Support\UrlAuditor;

/**
 * Package entry point (the Triomize facade resolves to this class).
 */
class Triomize
{
    private const LLMS_CACHE_KEY = 'triomize.llms';

    /**
     * @param  array<string, mixed>  $config
     */
    public function __construct(
        private readonly array $config,
        private readonly Engine $engine,
        private readonly ModelContextBuilder $contexts,
        private readonly RobotsSource $robots,
        private readonly Cache $cache,
    ) {
    }

    public function engine(): Engine
    {
        return $this->engine;
    }

    /**
     * Scoring without persistence: pass your own context.
     *
     * @param  list<string>|null  $matrices
     */
    public function analyzeContext(AnalysisContext $context, ?array $matrices = null): Report
    {
        return $this->engine->analyze($context, $matrices ?? $this->matrices());
    }

    /**
     * Analyze an Eloquent model and (by default) store the result.
     *
     * @param  array<string, mixed>  $overrides  AnalysisContext attributes.
     */
    public function analyze(Model $model, bool $persist = true, array $overrides = []): Report
    {
        $analysis = $this->analysisFor($model);

        $context = $this->contexts->build($model, $analysis, $overrides);

        $words = Text::wordCount(Text::plain($context->html));
        $lastUpdate = $this->substantiveUpdate($analysis, $words, $context);
        $context->lastSubstantiveUpdate = $lastUpdate;

        $report = $this->analyzeContext($context);

        if ($persist && $model->exists) {
            $this->store($model, $analysis, $report, $context, $words, $lastUpdate);
        }

        return $report;
    }

    /**
     * Fetch a live URL and score it. Works for any website, not just Laravel apps.
     *
     * @param  list<string>|null  $matrices
     */
    public function audit(string $url, string $focusKeyword = '', ?array $matrices = null, string $pageType = 'blog_post', bool $trusted = false): Report
    {
        $auditor = new UrlAuditor((array) ($this->config['http'] ?? []));

        return $this->analyzeContext($auditor->context($url, $focusKeyword, $pageType, $trusted), $matrices);
    }

    public function contextFor(Model $model, array $overrides = [], bool $light = false): AnalysisContext
    {
        return $this->contexts->build($model, $this->analysisFor($model), $overrides, $light);
    }

    /**
     * Uses the model's (possibly eager-loaded) relation, so looping over eager-loaded
     * models does not issue one query per model.
     */
    private function analysisFor(Model $model): ?Analysis
    {
        if (! $model->exists) {
            return null;
        }

        return method_exists($model, 'triomize')
            ? $model->triomize
            : $model->morphOne(Analysis::class, 'analyzable')->first();
    }

    /**
     * JSON-LD <script> tag for a model, or '' when nothing applies.
     */
    public function schemaFor(Model $model): string
    {
        // Schema does not need robots.txt, sitemap or duplicate-keyword lookups, so use the light context
        // and cache the result until the model or its stored settings change.
        $build = fn (): string => $this->schemaGenerator()->toJsonLd($this->contextFor($model, light: true));
        $ttl = (int) ($this->config['schema']['cache_ttl'] ?? 3600);

        if ($ttl <= 0 || ! $model->exists) {
            return $build();
        }

        $key = sprintf(
            'triomize.schema.%s.%s.%s.%s',
            $model->getMorphClass(),
            $model->getKey(),
            $model->getAttribute('updated_at')?->getTimestamp() ?? 0,
            $this->analysisFor($model)?->updated_at?->getTimestamp() ?? 0,
        );

        return $this->cache->remember($key, $ttl, $build);
    }

    public function schemaGenerator(): SchemaGenerator
    {
        return new SchemaGenerator((array) ($this->config['schema'] ?? []), [
            'name' => $this->config['site']['brand_name'] ?? $this->contexts->siteName(),
            'url' => $this->contexts->siteUrl(),
            'logo_url' => $this->config['site']['logo_url'] ?? null,
            'description' => $this->config['site']['description'] ?? null,
        ]);
    }

    public function llmsTxt(): string
    {
        $ttl = (int) ($this->config['llms']['cache_ttl'] ?? 3600);

        if ($ttl <= 0) {
            return $this->buildLlms();
        }

        return $this->cache->remember(self::LLMS_CACHE_KEY, $ttl, fn (): string => $this->buildLlms());
    }

    public function flushLlmsCache(): void
    {
        $this->cache->forget(self::LLMS_CACHE_KEY);
    }

    public function robotsTxt(): string
    {
        return (new RobotsTxtGenerator(
            (array) ($this->config['robots']['rules'] ?? []),
            $this->contexts->siteUrl() ?: null
        ))->generate();
    }

    public function indexNow(): IndexNowClient
    {
        $c = (array) ($this->config['indexnow'] ?? []);

        return new IndexNowClient($c['key'] ?? null, $c['endpoint'] ?? 'https://api.indexnow.org/indexnow', (int) ($c['timeout'] ?? 10));
    }

    /**
     * @return list<string>
     */
    public function matrices(): array
    {
        return array_values(array_intersect(
            (array) ($this->config['checks']['matrices'] ?? ['seo', 'aeo', 'geo']),
            $this->engine->matrices()
        ));
    }

    /**
     * @return array<string, int>
     */
    public function thresholds(): array
    {
        return (array) ($this->config['thresholds'] ?? ['good' => 75, 'average' => 50]);
    }

    public function urlFor(Model $model): string
    {
        return $this->contexts->describe($model)['url'];
    }

    private function buildLlms(): string
    {
        return (new LlmsTxtGenerator(
            (array) ($this->config['llms'] ?? []),
            $this->contexts->siteName(),
            $this->config['site']['description'] ?? null,
            fn (Model $m): array => $this->contexts->describe($m),
        ))->generate();
    }

    /**
     * A change of more than 50 words counts as a substantive update (resets the freshness clock).
     */
    private function substantiveUpdate(?Analysis $analysis, int $words, AnalysisContext $context): \DateTimeInterface
    {
        if ($analysis === null || $analysis->last_word_count === null) {
            return $context->publishedAt ?? $context->modifiedAt ?? now();
        }

        if (abs($words - $analysis->last_word_count) > 50 || $analysis->last_substantive_update_at === null) {
            return now();
        }

        return $analysis->last_substantive_update_at;
    }

    private function store(Model $model, ?Analysis $analysis, Report $report, AnalysisContext $context, int $words, \DateTimeInterface $lastUpdate): void
    {
        $values = [
            'focus_keyword' => $context->focusKeyword !== '' ? $context->focusKeyword : null,
            'page_type' => $context->pageType,
            'seo_score' => $report->seo?->score,
            'aeo_score' => $report->aeo?->score,
            'geo_score' => $report->geo?->score,
            'seo_checks' => $report->seo?->checks,
            'aeo_checks' => $report->aeo?->checks,
            'geo_checks' => $report->geo?->checks,
            'last_word_count' => $words,
            'last_substantive_update_at' => $lastUpdate,
            'scored_at' => now(),
        ];

        // Matrices that were not run keep their previous values.
        $values = array_filter($values, static fn ($v, $k): bool => $v !== null || in_array($k, ['focus_keyword'], true), ARRAY_FILTER_USE_BOTH);

        if ($analysis === null) {
            $model->morphOne(Analysis::class, 'analyzable')->create($values);
        } else {
            $analysis->update($values);
        }

        $model->unsetRelation('triomize');
    }
}
