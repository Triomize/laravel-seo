<?php

declare(strict_types=1);

namespace Triomize\LaravelSeo\Support;

use Carbon\CarbonInterface;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Throwable;
use Triomize\LaravelSeo\Models\Analysis;

/**
 * Turns an Eloquent model (plus its stored Analysis settings) into an AnalysisContext.
 *
 * Priority, highest first: explicit overrides, a model's triomizeAttributes() method,
 * stored per-model settings, config field mapping, auto-detected column names.
 */
final class ModelContextBuilder
{
    private const CANDIDATES = [
        'title' => ['seo_title', 'meta_title', 'title', 'name', 'headline'],
        'page_title' => ['title', 'name', 'headline'],
        'content' => ['content', 'body', 'html', 'text', 'description'],
        'meta_description' => ['meta_description', 'seo_description', 'excerpt', 'summary'],
        'slug' => ['slug'],
        'focus_keyword' => ['focus_keyword', 'keyword'],
        'image' => ['featured_image', 'image', 'cover_image', 'cover', 'thumbnail', 'image_url'],
        'image_alt' => ['featured_image_alt', 'image_alt', 'cover_alt', 'thumbnail_alt'],
        'published_at' => ['published_at', 'publish_at', 'created_at'],
        'modified_at' => ['updated_at', 'modified_at'],
        'noindex' => ['noindex', 'is_noindex'],
        'canonical' => ['canonical_url', 'canonical'],
        'page_type' => ['page_type'],
    ];

    /**
     * @param  array<string, mixed>  $config  The full 'triomize' config array.
     */
    public function __construct(
        private readonly array $config,
        private readonly RobotsSource $robots,
        private readonly string $publicPath,
        private readonly string $fallbackSiteUrl,
        private readonly string $fallbackSiteName,
    ) {
    }

    /**
     * @param  array<string, mixed>  $overrides  AnalysisContext attributes.
     * @param  bool  $light  Skip robots.txt, sitemap and duplicate-keyword lookups (enough for schema output).
     */
    public function build(Model $model, ?Analysis $analysis = null, array $overrides = [], bool $light = false): AnalysisContext
    {
        $map = $this->mapping($model);
        $settings = $analysis?->settings ?? [];
        $site = $this->config['site'] ?? [];

        $raw = (string) $this->pick($model, $map, 'content', '');
        $html = ($map['content_format'] ?? 'html') === 'markdown' ? $this->markdown($raw) : $raw;

        $slug = (string) $this->pick($model, $map, 'slug', '');
        $heading = (string) $this->pick($model, $map, 'page_title', '');
        $siteUrl = $this->siteUrl();
        $url = $this->urlFor($model, $slug);

        $author = $this->author($model, $map);

        $focus = (string) ($analysis?->focus_keyword ?: $this->pick($model, $map, 'focus_keyword', ''));
        $image = $this->pick($model, $map, 'image');
        $imageAlt = $this->pick($model, $map, 'image_alt');

        $context = new AnalysisContext(
            html: $html,
            title: (string) ($settings['seo_title'] ?? $this->pick($model, $map, 'title', $heading)),
            pageTitle: $heading,
            metaDescription: (string) ($settings['meta_description'] ?? $this->pick($model, $map, 'meta_description', '')),
            focusKeyword: $focus,
            supportingKeywords: array_values((array) ($settings['supporting_keywords'] ?? [])),
            pageType: (string) ($analysis?->page_type ?: $this->pick($model, $map, 'page_type', 'blog_post')),
            url: $url,
            slug: $slug,
            noindex: (bool) ($settings['noindex'] ?? $this->pick($model, $map, 'noindex', false)),
            canonical: $settings['canonical'] ?? $this->pick($model, $map, 'canonical') ?: null,
            hasViewport: $site['viewport'] ?? null,
            sitemapAvailable: $light ? null : $this->sitemap($site['sitemap'] ?? null),
            robotsTxt: $light ? null : $this->robots->get(),
            llmsTxtActive: (bool) ($this->config['llms']['enabled'] ?? false),
            keywordUsedElsewhere: ! $light && $focus !== '' && $this->keywordUsedElsewhere($model, $focus),
            hasFeaturedImage: ! empty($image),
            featuredImageAlt: is_string($imageAlt) ? $imageAlt : null,
            brandName: $site['brand_name'] ?? null,
            organizationSchema: ! empty($site['brand_name']) && ($this->config['schema']['organization'] ?? true),
            articleSchema: (bool) ($this->config['schema']['article'] ?? true),
            authorName: $author['name'],
            authorBio: $author['bio'],
            authorUrl: $author['url'],
            authorProfileUrl: $author['url'],
            authorSameAs: $author['same_as'],
            authorBoxActive: $author['name'] !== '',
            publishedAt: $this->date($this->pick($model, $map, 'published_at')),
            modifiedAt: $this->date($this->pick($model, $map, 'modified_at')),
            lastSubstantiveUpdate: $analysis?->last_substantive_update_at,
            faqPairs: array_values((array) ($settings['faq'] ?? [])),
            aeoQuestions: array_values((array) ($settings['aeo_questions'] ?? [])),
            imageUrl: is_string($image) ? $this->absolute($image, $siteUrl) : null,
        );

        $custom = method_exists($model, 'triomizeAttributes') ? (array) $model->triomizeAttributes() : [];

        return $context->with([...$custom, ...$overrides]);
    }

    /**
     * Lightweight description for llms.txt (no analysis, no extra queries).
     *
     * @return array{title: string, url: string, description: string, author: ?string, date: ?string, noindex: bool}
     */
    public function describe(Model $model): array
    {
        $map = $this->mapping($model);
        $author = $this->author($model, $map);
        $date = $this->date($this->pick($model, $map, 'modified_at') ?? $this->pick($model, $map, 'published_at'));

        $custom = method_exists($model, 'triomizeAttributes') ? (array) $model->triomizeAttributes() : [];

        return [
            'title' => trim((string) ($custom['pageTitle'] ?? $this->pick($model, $map, 'page_title', ''))),
            'url' => (string) ($custom['url'] ?? $this->urlFor($model, (string) $this->pick($model, $map, 'slug', ''))),
            'description' => (string) ($custom['metaDescription'] ?? $this->pick($model, $map, 'meta_description', '')),
            'author' => $author['name'] !== '' ? $author['name'] : null,
            'date' => $date?->format('Y-m-d'),
            'noindex' => (bool) ($custom['noindex'] ?? $this->pick($model, $map, 'noindex', false)),
        ];
    }

    /**
     * Str::markdown() only exists from Laravel 9; fall back to league/commonmark directly (Laravel 8).
     */
    private function markdown(string $markdown): string
    {
        if (method_exists(Str::class, 'markdown')) {
            return (string) Str::markdown($markdown);
        }

        if (class_exists(\League\CommonMark\CommonMarkConverter::class)) {
            $converter = new \League\CommonMark\CommonMarkConverter();

            return (string) (method_exists($converter, 'convert') && ! method_exists($converter, 'convertToHtml')
                ? $converter->convert($markdown)
                : $converter->convertToHtml($markdown));
        }

        throw new \RuntimeException('content_format "markdown" needs league/commonmark. Run: composer require league/commonmark');
    }

    public function siteUrl(): string
    {
        return rtrim((string) ($this->config['site']['url'] ?? $this->fallbackSiteUrl), '/');
    }

    public function siteName(): string
    {
        return (string) ($this->config['site']['name'] ?? $this->fallbackSiteName);
    }

    /**
     * @return array<string, mixed>
     */
    private function mapping(Model $model): array
    {
        return (array) ($this->config['models'][$model::class] ?? []);
    }

    /**
     * @param  array<string, mixed>  $map
     */
    private function pick(Model $model, array $map, string $key, mixed $default = null): mixed
    {
        $candidates = isset($map[$key]) ? [$map[$key]] : (self::CANDIDATES[$key] ?? []);

        foreach ($candidates as $name) {
            if (! is_string($name)) {
                continue;
            }

            try {
                $value = $model->getAttribute($name);
            } catch (Throwable) {
                continue;
            }

            if ($value !== null && $value !== '') {
                return $value;
            }
        }

        return $default;
    }

    private function urlFor(Model $model, string $slug): string
    {
        if (method_exists($model, 'triomizeUrl')) {
            return (string) $model->triomizeUrl();
        }

        $explicit = $model->getAttribute('url');
        if (is_string($explicit) && $explicit !== '') {
            return $this->absolute($explicit, $this->siteUrl());
        }

        return $slug !== '' ? $this->siteUrl() . '/' . ltrim($slug, '/') : '';
    }

    private function absolute(string $url, string $siteUrl): string
    {
        return preg_match('#^https?://#i', $url) ? $url : $siteUrl . '/' . ltrim($url, '/');
    }

    /**
     * @param  array<string, mixed>  $map
     * @return array{name: string, bio: string, url: string, same_as: list<string>}
     */
    private function author(Model $model, array $map): array
    {
        $empty = ['name' => '', 'bio' => '', 'url' => '', 'same_as' => []];
        $relation = array_key_exists('author', $map) ? $map['author'] : 'author';

        if (! is_string($relation)) {
            return $empty;
        }

        try {
            $author = $model->getAttribute($relation);
        } catch (Throwable) {
            return $empty;
        }

        if (is_string($author)) {
            return ['name' => trim($author)] + $empty;
        }

        if (! $author instanceof Model) {
            return $empty;
        }

        $authorMap = (array) ($map['author_map'] ?? []);
        $get = static function (array $names) use ($author): ?string {
            foreach ($names as $n) {
                $v = $author->getAttribute($n);
                if (is_string($v) && trim($v) !== '') {
                    return trim($v);
                }
            }

            return null;
        };

        $sameAs = $author->getAttribute($authorMap['same_as'] ?? 'same_as') ?? $author->getAttribute('social_links');

        return [
            'name' => $get([$authorMap['name'] ?? 'name', 'full_name', 'display_name']) ?? '',
            'bio' => $get([$authorMap['bio'] ?? 'bio', 'about', 'description']) ?? '',
            'url' => $get([$authorMap['url'] ?? 'website', 'url', 'profile_url']) ?? '',
            'same_as' => is_array($sameAs) ? array_values(array_filter($sameAs, 'is_string')) : [],
        ];
    }

    private function date(mixed $value): ?DateTimeInterface
    {
        return match (true) {
            $value instanceof DateTimeInterface => $value,
            $value instanceof CarbonInterface => $value,
            is_string($value) && $value !== '' => date_create_immutable($value) ?: null,
            default => null,
        };
    }

    private function sitemap(?bool $configured): ?bool
    {
        if ($configured !== null) {
            return $configured;
        }

        foreach (['sitemap.xml', 'sitemap_index.xml'] as $file) {
            if (is_file(rtrim($this->publicPath, '/\\') . DIRECTORY_SEPARATOR . $file)) {
                return true;
            }
        }

        return null;
    }

    private function keywordUsedElsewhere(Model $model, string $keyword): bool
    {
        return Analysis::query()
            ->whereRaw('LOWER(focus_keyword) = ?', [mb_strtolower($keyword)])
            ->where(static function ($q) use ($model): void {
                $q->where('analyzable_type', '!=', $model->getMorphClass())
                    ->orWhere('analyzable_id', '!=', $model->getKey());
            })
            ->exists();
    }
}
