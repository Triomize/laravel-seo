<?php

declare(strict_types=1);

namespace Triomize\LaravelSeo\Support;

/**
 * Result of one scoring matrix (SEO, AEO or GEO).
 */
final class MatrixResult
{
    /**
     * @param  array<string, array<string, mixed>>  $checks
     */
    public function __construct(
        public readonly string $matrix,
        public readonly int $score,
        public readonly array $checks,
        public readonly bool $gated = false,
    ) {
    }

    /**
     * "good", "average" or "poor".
     *
     * @param  array{good?: int, average?: int}  $thresholds
     */
    public function grade(array $thresholds = []): string
    {
        $good = $thresholds['good'] ?? 75;
        $average = $thresholds['average'] ?? 50;

        return match (true) {
            $this->score >= $good => 'good',
            $this->score >= $average => 'average',
            default => 'poor',
        };
    }

    /**
     * Scored checks that did not earn full points, most valuable first.
     *
     * @return array<string, array<string, mixed>>
     */
    public function failing(): array
    {
        $failing = array_filter(
            $this->checks,
            static fn (array $c): bool => empty($c['informational'])
                && empty($c['is_penalty'])
                && ($c['max_points'] ?? 0) > 0
                && ($c['points'] ?? 0) < ($c['max_points'] ?? 0)
        );

        uasort(
            $failing,
            static fn (array $a, array $b): int => (($b['max_points'] - $b['points']) <=> ($a['max_points'] - $a['points']))
        );

        return $failing;
    }

    /**
     * Number of checks that count towards the score (excludes informational and penalty rows).
     */
    public function scoredCheckCount(): int
    {
        return count(array_filter(
            $this->checks,
            static fn (array $c): bool => empty($c['informational']) && empty($c['is_penalty']) && ($c['max_points'] ?? 0) > 0
        ));
    }

    /**
     * @return array{matrix: string, score: int, gated: bool, checks: array<string, array<string, mixed>>}
     */
    public function toArray(): array
    {
        return [
            'matrix' => $this->matrix,
            'score' => $this->score,
            'gated' => $this->gated,
            'checks' => $this->checks,
        ];
    }
}
