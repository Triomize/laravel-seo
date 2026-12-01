<?php

declare(strict_types=1);

namespace Triomize\LaravelSeo\Support;

/**
 * Small, dependency-free text helpers shared by the analyzers.
 */
final class Text
{
    /**
     * Strip tags, including the contents of <script> and <style> blocks.
     */
    public static function stripTags(string $html): string
    {
        $html = (string) preg_replace('#<(script|style|noscript)\b[^>]*>.*?</\1>#is', ' ', $html);

        return strip_tags($html);
    }

    /**
     * Plain text of an HTML fragment, with whitespace collapsed and entities decoded.
     * Tags are replaced with spaces so "word<br>word" does not merge into one word.
     */
    public static function plain(string $html): string
    {
        $text = (string) preg_replace('/<[^>]+>/', ' ', self::removeNonContent($html));
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }

    public static function removeNonContent(string $html): string
    {
        return (string) preg_replace('#<(script|style|noscript)\b[^>]*>.*?</\1>#is', ' ', $html);
    }

    /**
     * @return list<string>
     */
    public static function words(string $text): array
    {
        $parts = preg_split('/\s+/u', trim($text), -1, PREG_SPLIT_NO_EMPTY);

        return $parts === false ? [] : array_values($parts);
    }

    public static function wordCount(string $text): int
    {
        return count(self::words($text));
    }

    /**
     * Lower-case URL slug (accents transliterated, apostrophes dropped), used to
     * test whether a keyword appears in a URL slug.
     */
    public static function slug(string $value): string
    {
        $value = mb_strtolower(trim($value), 'UTF-8');
        $value = str_replace(["'", "\u{2019}", "\u{2018}"], '', $value);

        if (function_exists('iconv')) {
            $ascii = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $value);
            if (is_string($ascii) && $ascii !== '') {
                $value = $ascii;
            }
        }

        $value = (string) preg_replace('/[^a-z0-9]+/', '-', $value);

        return trim($value, '-');
    }

    /**
     * "3 days", "2 hours" ... between two unix timestamps (absolute difference).
     */
    public static function humanTimeDiff(int $from, int $to): string
    {
        $diff = abs($to - $from);

        $units = [
            ['year', 31_536_000],
            ['month', 2_592_000],
            ['week', 604_800],
            ['day', 86_400],
            ['hour', 3_600],
            ['min', 60],
        ];

        foreach ($units as [$name, $seconds]) {
            if ($diff >= $seconds) {
                $count = (int) round($diff / $seconds);
                $label = $count === 1 ? $name : $name . 's';

                return $count . ' ' . $label;
            }
        }

        return $diff . ' secs';
    }

    /**
     * Host of a URL, lower-cased, or null for relative / invalid URLs.
     */
    public static function host(?string $url): ?string
    {
        if ($url === null || $url === '') {
            return null;
        }

        $host = parse_url($url, PHP_URL_HOST);

        return is_string($host) && $host !== '' ? strtolower($host) : null;
    }
}
