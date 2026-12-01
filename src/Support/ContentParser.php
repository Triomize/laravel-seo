<?php

declare(strict_types=1);

namespace Triomize\LaravelSeo\Support;

/**
 * Turns content HTML into the structured facts the analyzers score.
 *
 * Deliberately regex based (as in the original WordPress plugin) because the
 * input is usually an HTML *fragment* from a rich-text editor, not a full
 * document, and the scoring thresholds were tuned against these exact rules.
 */
final class ContentParser
{
    /**
     * Link schemes that are neither pages on this site nor outbound citations.
     */
    private const IGNORED_SCHEMES = ['mailto', 'tel', 'sms', 'javascript', 'data', 'ftp'];

    public function parse(AnalysisContext $context): ParsedContent
    {
        $html = $context->html;

        // Strip CMS block comments such as <!-- wp:paragraph --> if the content came from one.
        $cleanHtml = (string) preg_replace('/<!--\s+\/?wp:.*?\s+-->/s', '', $html);

        $plain = Text::plain($cleanHtml);
        $words = Text::words($plain);
        $links = $this->links($html);

        return new ParsedContent(
            html: $html,
            plainText: $plain,
            words: $words,
            wordCount: count($words),
            images: $this->images($html, $context),
            internalLinks: $this->countInternal($links, $context->siteHost()),
            externalLinks: $this->externalHosts($links, $context->siteHost()),
            links: $links,
            headings: $this->headings($html),
            avgSentenceLength: $this->averageSentenceLength($plain),
        );
    }

    /**
     * @return list<array{tag: string, alt: string}>
     */
    private function images(string $html, AnalysisContext $context): array
    {
        $images = [];

        if (preg_match_all('/<img\b[^>]*>/i', $html, $matches)) {
            foreach ($matches[0] as $tag) {
                $alt = '';
                if (preg_match('/\balt\s*=\s*(["\'])(.*?)\1/is', $tag, $alt_match)) {
                    $alt = trim(html_entity_decode($alt_match[2], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                }
                $images[] = ['tag' => $tag, 'alt' => $alt];
            }
        }

        // A featured / hero image usually lives outside the body HTML.
        if ($context->hasFeaturedImage) {
            $images[] = ['tag' => 'featured-image', 'alt' => trim((string) $context->featuredImageAlt)];
        }

        return $images;
    }

    /**
     * @return list<array{href: string, host: ?string, rel: string}>
     */
    private function links(string $html): array
    {
        $links = [];

        if (! preg_match_all('/<a\b([^>]*)>/i', $html, $matches)) {
            return $links;
        }

        foreach ($matches[1] as $attrs) {
            if (! preg_match('/\bhref\s*=\s*(["\'])(.*?)\1/is', $attrs, $href)) {
                continue;
            }

            $target = trim(html_entity_decode($href[2], ENT_QUOTES | ENT_HTML5, 'UTF-8'));

            // Same-page fragment links (table-of-contents jumps) are neither internal nor external links.
            if ($target === '' || $target[0] === '#') {
                continue;
            }

            $scheme = parse_url($target, PHP_URL_SCHEME);
            if (is_string($scheme) && in_array(strtolower($scheme), self::IGNORED_SCHEMES, true)) {
                continue;
            }

            $rel = '';
            if (preg_match('/\brel\s*=\s*(["\'])(.*?)\1/is', $attrs, $relMatch)) {
                $rel = strtolower($relMatch[2]);
            }

            $links[] = ['href' => $target, 'host' => Text::host($target), 'rel' => $rel];
        }

        return $links;
    }

    /**
     * @param  list<array{href: string, host: ?string, rel: string}>  $links
     */
    private function countInternal(array $links, ?string $siteHost): int
    {
        $count = 0;

        foreach ($links as $link) {
            if ($link['host'] === null || $link['host'] === $siteHost) {
                $count++;
            }
        }

        return $count;
    }

    /**
     * @param  list<array{href: string, host: ?string, rel: string}>  $links
     * @return list<string>
     */
    private function externalHosts(array $links, ?string $siteHost): array
    {
        $hosts = [];

        foreach ($links as $link) {
            if ($link['host'] !== null && $link['host'] !== $siteHost) {
                $hosts[] = $link['host'];
            }
        }

        return $hosts;
    }

    /**
     * @return list<array{level: int, text: string}>
     */
    private function headings(string $html): array
    {
        $headings = [];

        if (preg_match_all('/<h([1-6])\b[^>]*>(.*?)<\/h\1>/is', $html, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $m) {
                $headings[] = [
                    'level' => (int) $m[1],
                    'text' => trim(html_entity_decode(Text::stripTags($m[2]), ENT_QUOTES | ENT_HTML5, 'UTF-8')),
                ];
            }
        }

        return $headings;
    }

    private function averageSentenceLength(string $plain): float
    {
        $sentences = preg_split('/(?<=[.?!])\s+/u', $plain) ?: [];
        $lengths = [];

        foreach ($sentences as $sentence) {
            $count = Text::wordCount($sentence);
            if ($count > 0) {
                $lengths[] = $count;
            }
        }

        return $lengths === [] ? 0.0 : array_sum($lengths) / count($lengths);
    }
}
