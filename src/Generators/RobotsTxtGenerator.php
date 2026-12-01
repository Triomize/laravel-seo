<?php

declare(strict_types=1);

namespace Triomize\LaravelSeo\Generators;

/**
 * Builds a robots.txt that explicitly welcomes (or blocks) AI crawlers.
 */
final class RobotsTxtGenerator
{
    /**
     * @param  array{allow_ai_crawlers?: list<string>, disallow_ai_crawlers?: list<string>, disallow_paths?: list<string>, sitemap?: ?string}  $rules
     */
    public function __construct(private readonly array $rules = [], private readonly ?string $siteUrl = null)
    {
    }

    public function generate(): string
    {
        $out = [];

        foreach ($this->rules['allow_ai_crawlers'] ?? [] as $bot) {
            $out[] = "User-agent: {$bot}";
            $out[] = 'Allow: /';
            $out[] = '';
        }

        foreach ($this->rules['disallow_ai_crawlers'] ?? [] as $bot) {
            $out[] = "User-agent: {$bot}";
            $out[] = 'Disallow: /';
            $out[] = '';
        }

        $out[] = 'User-agent: *';
        $paths = $this->rules['disallow_paths'] ?? [];

        if ($paths === []) {
            $out[] = 'Disallow:';
        }

        foreach ($paths as $path) {
            $out[] = 'Disallow: ' . $path;
        }

        $sitemap = $this->rules['sitemap'] ?? ($this->siteUrl ? rtrim($this->siteUrl, '/') . '/sitemap.xml' : null);

        if ($sitemap) {
            $out[] = '';
            $out[] = 'Sitemap: ' . $sitemap;
        }

        return implode("\n", $out) . "\n";
    }
}
