<?php

declare(strict_types=1);

namespace Triomize\LaravelSeo\Generators;

use DateTimeInterface;
use Triomize\LaravelSeo\Support\AnalysisContext;
use Triomize\LaravelSeo\Support\FaqExtractor;
use Triomize\LaravelSeo\Support\Text;

/**
 * Schema.org JSON-LD builders (Organization, Article/BlogPosting, Person, FAQPage, Speakable).
 * Pure functions of an AnalysisContext, no framework access.
 */
final class SchemaGenerator
{
    /**
     * @param  array{organization?: bool, article?: bool, author?: bool, faq?: bool}  $enabled
     * @param  array{name?: ?string, url?: ?string, logo_url?: ?string, description?: ?string}  $site
     */
    public function __construct(private readonly array $enabled = [], private readonly array $site = [])
    {
    }

    /**
     * Full @graph for a piece of content.
     *
     * @return array<string, mixed>|null  Null when nothing is enabled or applicable.
     */
    public function graph(AnalysisContext $context): ?array
    {
        $nodes = [];

        if ($this->on('organization') && ($org = $this->organization($context))) {
            $nodes[] = $org;
        }

        $author = $this->on('author') ? $this->person($context) : null;

        if ($this->on('article') && ($article = $this->article($context))) {
            $nodes[] = $article;
        } elseif ($author) {
            $nodes[] = $author;
        }

        if ($this->on('faq') && ($faq = $this->faq($context))) {
            $nodes[] = $faq;
        }

        if ($nodes === []) {
            return null;
        }

        return ['@context' => 'https://schema.org', '@graph' => $nodes];
    }

    public function toJsonLd(AnalysisContext $context): string
    {
        $graph = $this->graph($context);

        if ($graph === null) {
            return '';
        }

        // JSON_HEX_TAG keeps "</script>" inside content from closing the tag early.
        $json = json_encode($graph, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP);

        return '<script type="application/ld+json">' . $json . '</script>';
    }

    /**
     * @return array<string, mixed>|null
     */
    public function organization(AnalysisContext $context): ?array
    {
        $name = $context->brandName ?: ($this->site['name'] ?? null);

        if (! $name) {
            return null;
        }

        $siteUrl = $this->siteUrl($context);

        return array_filter([
            '@type' => 'Organization',
            '@id' => $siteUrl . '#organization',
            'name' => $name,
            'url' => $siteUrl,
            'description' => $this->site['description'] ?? null,
            'logo' => ! empty($this->site['logo_url'])
                ? ['@type' => 'ImageObject', 'url' => $this->site['logo_url']]
                : null,
        ]);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function person(AnalysisContext $context): ?array
    {
        if ($context->authorName === '') {
            return null;
        }

        return array_filter([
            '@type' => 'Person',
            '@id' => ($context->authorProfileUrl ?: $this->siteUrl($context)) . '#author-' . Text::slug($context->authorName),
            'name' => $context->authorName,
            'description' => $context->authorBio ?: null,
            'url' => $context->authorProfileUrl ?: ($context->authorUrl ?: null),
            'sameAs' => $context->authorSameAs !== [] ? array_values($context->authorSameAs) : null,
        ]);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function article(AnalysisContext $context): ?array
    {
        if ($context->url === '' || $context->heading() === '') {
            return null;
        }

        $type = match ($context->pageType) {
            'news_press' => 'NewsArticle',
            'blog_post', 'how_to_guide' => 'BlogPosting',
            default => 'Article',
        };

        $siteUrl = $this->siteUrl($context);
        $org = $context->brandName || ! empty($this->site['name']);

        return array_filter([
            '@type' => $type,
            '@id' => $context->url . '#article',
            'mainEntityOfPage' => ['@type' => 'WebPage', '@id' => $context->url],
            'headline' => mb_substr($context->headline ?: $context->heading(), 0, 110),
            'description' => $context->metaDescription ?: null,
            'image' => $context->imageUrl ?: null,
            'datePublished' => $this->iso($context->publishedAt),
            'dateModified' => $this->iso($context->modifiedAt ?? $context->publishedAt),
            'author' => $this->on('author') ? $this->person($context) : null,
            'publisher' => $org ? ['@id' => $siteUrl . '#organization'] : null,
            'keywords' => $context->focusKeyword !== ''
                ? implode(', ', array_filter([$context->focusKeyword, ...$context->supportingKeywords]))
                : null,
            'speakable' => $context->speakable ? [
                '@type' => 'SpeakableSpecification',
                'cssSelector' => ['h1', '.triomize-summary', 'article p:first-of-type'],
            ] : null,
        ]);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function faq(AnalysisContext $context): ?array
    {
        $pairs = $context->faqPairs !== []
            ? FaqExtractor::normalize($context->faqPairs)
            : FaqExtractor::strictOnly(FaqExtractor::fromHtml($context->html));

        if ($pairs === []) {
            return null;
        }

        return array_filter([
            '@type' => 'FAQPage',
            '@id' => $context->url !== '' ? $context->url . '#faq' : null,
            'mainEntity' => array_map(static fn (array $p): array => [
                '@type' => 'Question',
                'name' => $p['question'],
                'acceptedAnswer' => ['@type' => 'Answer', 'text' => $p['answer']],
            ], $pairs),
        ]);
    }

    private function on(string $key): bool
    {
        return (bool) ($this->enabled[$key] ?? true);
    }

    private function iso(?DateTimeInterface $date): ?string
    {
        return $date?->format(DATE_ATOM);
    }

    private function siteUrl(AnalysisContext $context): string
    {
        $url = $this->site['url'] ?? null;

        if (! $url && $context->url !== '') {
            $parts = parse_url($context->url);
            $url = ($parts['scheme'] ?? 'https') . '://' . ($parts['host'] ?? '');
        }

        return rtrim((string) $url, '/') . '/';
    }
}
