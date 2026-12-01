<?php

declare(strict_types=1);

namespace Triomize\LaravelSeo\Support;

/**
 * Structured facts extracted from the content HTML, shared by all analyzers.
 */
final class ParsedContent
{
    /**
     * @param  list<string>  $words
     * @param  list<array{tag: string, alt: string}>  $images
     * @param  list<string>  $externalLinks  Lower-cased hosts of external links.
     * @param  list<array{level: int, text: string}>  $headings
     * @param  list<array{href: string, host: ?string, rel: string}>  $links
     */
    public function __construct(
        public readonly string $html,
        public readonly string $plainText,
        public readonly array $words,
        public readonly int $wordCount,
        public readonly array $images,
        public readonly int $internalLinks,
        public readonly array $externalLinks,
        public readonly array $links,
        public readonly array $headings,
        public readonly float $avgSentenceLength,
    ) {
    }
}
