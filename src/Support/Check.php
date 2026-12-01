<?php

declare(strict_types=1);

namespace Triomize\LaravelSeo\Support;

/**
 * Builds the array shape used for every individual check result:
 *
 * [
 *   'passed'     => true|false|'partial',
 *   'points'     => int,
 *   'max_points' => int,
 *   'message'    => string,
 *   'tooltip'    => string,
 * ]
 *
 * Informational rows carry 'informational' => true and 0 max points;
 * penalty rows carry 'is_penalty' => true and negative points.
 */
final class Check
{
    /**
     * @param  bool|'partial'  $passed
     * @return array{passed: bool|string, points: int, max_points: int, message: string, tooltip: string}
     */
    public static function make(bool|string $passed, int|float $points, int $max, string $message, string $tooltip = ''): array
    {
        return [
            'passed' => $passed,
            'points' => (int) round($points),
            'max_points' => $max,
            'message' => $message,
            'tooltip' => $tooltip,
        ];
    }

    /**
     * @param  bool|'partial'  $passed
     * @return array<string, mixed>
     */
    public static function info(bool|string $passed, string $message, string $tooltip = ''): array
    {
        return self::make($passed, 0, 0, $message, $tooltip) + ['informational' => true];
    }

    /**
     * @return array<string, mixed>
     */
    public static function penalty(int $points, string $message, string $tooltip = ''): array
    {
        return self::make(false, -$points, 0, $message, $tooltip) + ['is_penalty' => true];
    }
}
