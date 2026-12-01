<?php

declare(strict_types=1);

namespace Triomize\LaravelSeo\Support;

use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Resolves the site's robots.txt for the GEO analyzer.
 *
 * Reading a file costs nothing. The 'url' source performs an HTTP request, so the
 * result (including failures) is cached - the WordPress plugin made this request
 * uncached on every save, and that is one of the things this package fixes.
 */
final class RobotsSource
{
    /**
     * @param  array<string, mixed>  $config  The 'robots' config block.
     */
    public function __construct(
        private readonly array $config,
        private readonly ?string $siteUrl,
        private readonly Cache $cache,
        private readonly string $publicPath,
        private readonly string $userAgent,
        private readonly int $timeout = 5,
    ) {
    }

    public function get(): ?string
    {
        return match ($this->config['source'] ?? 'file') {
            'inline' => $this->config['inline'] ?? null,
            'url' => $this->fromUrl(),
            default => $this->fromFile(),
        };
    }

    private function fromFile(): ?string
    {
        $path = rtrim($this->publicPath, '/\\') . DIRECTORY_SEPARATOR . 'robots.txt';

        if (is_readable($path)) {
            $content = file_get_contents($path);

            return $content === false ? null : $content;
        }

        return null;
    }

    private function fromUrl(): ?string
    {
        if (! $this->siteUrl) {
            return null;
        }

        $ttl = (int) ($this->config['cache_ttl'] ?? 900);
        $key = 'triomize.robots.' . md5($this->siteUrl);

        $cached = $this->cache->get($key);
        if ($cached !== null) {
            return $cached === '' ? null : $cached;
        }

        try {
            $response = Http::timeout($this->timeout)
                ->withUserAgent($this->userAgent)
                ->get(rtrim($this->siteUrl, '/') . '/robots.txt');

            $body = $response->successful() ? $response->body() : '';
        } catch (Throwable) {
            $body = '';
        }

        // Cache misses too (as ''), so an unreachable site isn't hit on every save.
        $this->cache->put($key, $body, max(60, $ttl));

        return $body === '' ? null : $body;
    }

    public function forget(): void
    {
        if ($this->siteUrl) {
            $this->cache->forget('triomize.robots.' . md5($this->siteUrl));
        }
    }
}
