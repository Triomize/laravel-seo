<?php

declare(strict_types=1);

namespace Triomize\LaravelSeo\Support;

use JsonSerializable;

/**
 * Combined output of an analysis run. Any matrix may be null when only a
 * subset was requested.
 */
final class Report implements JsonSerializable
{
    public function __construct(
        public readonly ?MatrixResult $seo = null,
        public readonly ?MatrixResult $aeo = null,
        public readonly ?MatrixResult $geo = null,
        public readonly int $wordCount = 0,
    ) {
    }

    /**
     * @return array<string, MatrixResult>
     */
    public function matrices(): array
    {
        return array_filter(
            ['seo' => $this->seo, 'aeo' => $this->aeo, 'geo' => $this->geo],
            static fn (?MatrixResult $m): bool => $m !== null
        );
    }

    public function get(string $matrix): ?MatrixResult
    {
        return $this->matrices()[$matrix] ?? null;
    }

    /**
     * Mean of the matrices that were run, rounded.
     */
    public function average(): int
    {
        $matrices = $this->matrices();

        if ($matrices === []) {
            return 0;
        }

        $sum = array_sum(array_map(static fn (MatrixResult $m): int => $m->score, $matrices));

        return (int) round($sum / count($matrices));
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $out = ['word_count' => $this->wordCount, 'average' => $this->average()];

        foreach ($this->matrices() as $key => $matrix) {
            $out[$key] = $matrix->toArray();
        }

        return $out;
    }

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
