<?php

declare(strict_types=1);

namespace Triomize\LaravelSeo;

use InvalidArgumentException;
use Triomize\LaravelSeo\Analyzers\AeoAnalyzer;
use Triomize\LaravelSeo\Analyzers\GeoAnalyzer;
use Triomize\LaravelSeo\Analyzers\SeoAnalyzer;
use Triomize\LaravelSeo\Contracts\Analyzer;
use Triomize\LaravelSeo\Support\AnalysisContext;
use Triomize\LaravelSeo\Support\ContentParser;
use Triomize\LaravelSeo\Support\MatrixResult;
use Triomize\LaravelSeo\Support\Report;

/**
 * The scoring engine. Framework-free: give it an AnalysisContext, get a Report.
 *
 *     $report = (new Engine())->analyze(AnalysisContext::make([
 *         'html' => '<p>...</p>', 'title' => '...', 'focusKeyword' => '...', 'url' => 'https://example.com/post',
 *     ]));
 *     $report->seo->score;
 */
final class Engine
{
    /** @var array<string, Analyzer> */
    private array $analyzers = [];

    /**
     * @param  list<Analyzer>|null  $analyzers  Defaults to the SEO, AEO and GEO analyzers.
     */
    public function __construct(
        ?array $analyzers = null,
        private readonly ContentParser $parser = new ContentParser(),
        private array $disabled = [],
    ) {
        foreach ($analyzers ?? [new SeoAnalyzer(), new AeoAnalyzer(), new GeoAnalyzer()] as $analyzer) {
            $this->analyzers[$analyzer->key()] = $analyzer;
        }
    }

    /**
     * Replace or add an analyzer (for custom matrices or customised scoring).
     */
    public function extend(Analyzer $analyzer): self
    {
        $this->analyzers[$analyzer->key()] = $analyzer;

        return $this;
    }

    /**
     * Switch individual checks off. The matrix score is rescaled over the checks that remain.
     *
     * @param  list<string>  $keys
     */
    public function disable(array $keys): self
    {
        $this->disabled = array_values(array_unique([...$this->disabled, ...$keys]));

        return $this;
    }

    /**
     * @return list<string>
     */
    public function matrices(): array
    {
        return array_keys($this->analyzers);
    }

    /**
     * Run some or all matrices.
     *
     * @param  list<string>|null  $only  e.g. ['seo'] or ['seo', 'geo']; null runs everything.
     */
    public function analyze(AnalysisContext $context, ?array $only = null): Report
    {
        $only ??= $this->matrices();

        foreach ($only as $key) {
            if (! isset($this->analyzers[$key])) {
                throw new InvalidArgumentException("Unknown matrix [{$key}]. Available: " . implode(', ', $this->matrices()) . '.');
            }
        }

        $parsed = $this->parser->parse($context);

        /** @var array<string, MatrixResult> $results */
        $results = [];
        foreach ($only as $key) {
            $results[$key] = $this->withoutDisabled($this->analyzers[$key]->analyze($context, $parsed));
        }

        return new Report(
            seo: $results['seo'] ?? null,
            aeo: $results['aeo'] ?? null,
            geo: $results['geo'] ?? null,
            wordCount: $parsed->wordCount,
        );
    }

    public function analyzeMatrix(AnalysisContext $context, string $matrix): MatrixResult
    {
        return $this->analyze($context, [$matrix])->get($matrix);
    }

    private function withoutDisabled(MatrixResult $result): MatrixResult
    {
        $removed = array_intersect_key($result->checks, array_flip($this->disabled));

        if ($removed === []) {
            return $result;
        }

        $checks = array_diff_key($result->checks, $removed);
        $earned = 0;
        $max = 0;

        foreach ($checks as $check) {
            if (! empty($check['informational'])) {
                continue;
            }
            $earned += (int) ($check['points'] ?? 0);
            $max += (int) ($check['max_points'] ?? 0);
        }

        $score = $max > 0 ? (int) round($earned / $max * 100) : 0;
        $score = max(0, min($result->gated ? 40 : 100, $score));

        return new MatrixResult($result->matrix, $score, $checks, $result->gated);
    }
}
