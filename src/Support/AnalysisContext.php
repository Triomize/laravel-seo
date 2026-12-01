<?php

declare(strict_types=1);

namespace Triomize\LaravelSeo\Support;

use DateTimeInterface;

/**
 * Everything the analyzers need to know about the content being scored.
 *
 * In WordPress this information was spread across post meta, options, theme
 * support checks and other plugins. Here it is one plain object that the
 * Laravel layer (or your own code) fills in, so the analyzers stay free of any
 * framework or database access.
 *
 * Nullable "environment" fields mean "unknown": the analyzer awards partial
 * credit or an assumed result instead of failing the check outright.
 */
final class AnalysisContext
{
    /**
     * @param  string  $html  Body HTML (or Markdown-rendered HTML) of the content.
     * @param  string  $title  SEO title (the <title> tag).
     * @param  string  $pageTitle  On-page heading (H1). Falls back to $title when empty.
     * @param  string  $metaDescription  Meta description.
     * @param  string  $focusKeyword  Primary keyword; most keyword checks are skipped when empty.
     * @param  list<string>  $supportingKeywords
     * @param  string  $pageType  blog_post, faq_page, homepage, about_page, landing_page, service_page, news_press, product_page, how_to_guide.
     * @param  string  $url  Canonical public URL of the page.
     * @param  string  $slug  URL slug (last path segment).
     * @param  ?bool  $hasViewport  Whether a viewport meta tag is present; null = unknown.
     * @param  ?bool  $sitemapAvailable  Whether an XML sitemap exists; null = unknown.
     * @param  ?string  $robotsTxt  Contents of the site's robots.txt; null/empty = unavailable (treated as "all allowed").
     * @param  ?bool  $llmsTxtActive  Whether /llms.txt is served (informational check only).
     * @param  bool  $keywordUsedElsewhere  True when another page already targets the same focus keyword.
     * @param  ?string  $brandName  Organisation / brand name.
     * @param  ?bool  $organizationSchema  Whether Organization JSON-LD is emitted; null = derive from $brandName.
     * @param  bool  $articleSchema  Whether Article/BlogPosting JSON-LD is emitted for this content.
     * @param  list<array{question: string, answer: string}>  $faqPairs  Explicit FAQ pairs (authoritative when non-empty).
     * @param  list<array{type?: string, completion?: string, full_question?: string}>  $aeoQuestions  Declared "answer engine intent" questions.
     * @param  list<string>  $authorSameAs  External identity URLs (LinkedIn, X, GitHub ...).
     * @param  ?string  $imageUrl  Main image URL (used for Article schema).
     * @param  ?string  $headline  Schema headline; falls back to the page title.
     * @param  bool  $speakable  Emit Speakable schema.
     */
    public function __construct(
        public string $html = '',
        public string $title = '',
        public string $pageTitle = '',
        public string $metaDescription = '',
        public string $focusKeyword = '',
        public array $supportingKeywords = [],
        public string $pageType = 'blog_post',
        public string $url = '',
        public string $slug = '',
        public bool $noindex = false,
        public ?string $canonical = null,
        public ?bool $hasViewport = null,
        public ?bool $sitemapAvailable = null,
        public ?string $robotsTxt = null,
        public ?bool $llmsTxtActive = null,
        public bool $keywordUsedElsewhere = false,
        public bool $hasFeaturedImage = false,
        public ?string $featuredImageAlt = null,
        public ?string $brandName = null,
        public ?bool $organizationSchema = null,
        public bool $articleSchema = true,
        public string $authorName = '',
        public string $authorBio = '',
        public string $authorUrl = '',
        public string $authorProfileUrl = '',
        public array $authorSameAs = [],
        public bool $authorBoxActive = false,
        public ?DateTimeInterface $publishedAt = null,
        public ?DateTimeInterface $modifiedAt = null,
        public ?DateTimeInterface $lastSubstantiveUpdate = null,
        public array $faqPairs = [],
        public array $aeoQuestions = [],
        public ?string $imageUrl = null,
        public ?string $headline = null,
        public bool $speakable = false,
        public ?DateTimeInterface $now = null,
    ) {
    }

    /**
     * Build a context from an associative array. Unknown keys raise an exception so typos are caught early.
     *
     * @param  array<string, mixed>  $attributes
     */
    public static function make(array $attributes = []): self
    {
        $context = new self();

        foreach ($attributes as $key => $value) {
            if (! property_exists($context, $key)) {
                throw new \InvalidArgumentException("Unknown AnalysisContext attribute [{$key}].");
            }
            $context->{$key} = $value;
        }

        return $context;
    }

    /**
     * Copy of this context with some attributes replaced (used for live previews).
     *
     * @param  array<string, mixed>  $attributes
     */
    public function with(array $attributes): self
    {
        $copy = clone $this;

        foreach ($attributes as $key => $value) {
            if (! property_exists($copy, $key)) {
                throw new \InvalidArgumentException("Unknown AnalysisContext attribute [{$key}].");
            }
            $copy->{$key} = $value;
        }

        return $copy;
    }

    /**
     * The H1 / on-page title: explicit page title, else the SEO title.
     */
    public function heading(): string
    {
        return trim($this->pageTitle !== '' ? $this->pageTitle : $this->title);
    }

    public function siteHost(): ?string
    {
        return Text::host($this->url);
    }

    public function currentTime(): int
    {
        return ($this->now ?? new \DateTimeImmutable())->getTimestamp();
    }

    /**
     * Unix timestamp of the last substantive edit, falling back to the modified or published date, then "now".
     */
    public function freshnessTimestamp(): int
    {
        return ($this->lastSubstantiveUpdate ?? $this->modifiedAt ?? $this->publishedAt)?->getTimestamp()
            ?? $this->currentTime();
    }

    public function hasOrganizationSchema(): bool
    {
        return $this->organizationSchema ?? ($this->brandName !== null && $this->brandName !== '');
    }
}
