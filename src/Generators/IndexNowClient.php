<?php

declare(strict_types=1);

namespace Triomize\LaravelSeo\Generators;

use Illuminate\Support\Facades\Http;
use InvalidArgumentException;

/**
 * IndexNow submission over Laravel's HTTP client (https://www.indexnow.org).
 */
final class IndexNowClient
{
    public function __construct(
        private readonly ?string $key,
        private readonly string $endpoint = 'https://api.indexnow.org/indexnow',
        private readonly int $timeout = 10,
    ) {
    }

    public static function generateKey(): string
    {
        return bin2hex(random_bytes(16));
    }

    public function isConfigured(): bool
    {
        return is_string($this->key) && preg_match('/^[a-zA-Z0-9-]{8,128}$/', $this->key) === 1;
    }

    /**
     * Submit one or more URLs. All URLs must be on the same host.
     *
     * @param  list<string>|string  $urls
     * @return array{ok: bool, status: int, submitted: int}
     */
    public function submit(array|string $urls): array
    {
        if (! $this->isConfigured()) {
            throw new InvalidArgumentException('IndexNow key is missing or invalid. Run: php artisan triomize:indexnow --generate-key');
        }

        $urls = array_values(array_unique(array_filter((array) $urls)));

        if ($urls === []) {
            return ['ok' => true, 'status' => 0, 'submitted' => 0];
        }

        $host = parse_url($urls[0], PHP_URL_HOST);
        $scheme = parse_url($urls[0], PHP_URL_SCHEME) ?: 'https';

        if (! $host) {
            throw new InvalidArgumentException("Invalid URL [{$urls[0]}].");
        }

        $urls = array_values(array_filter($urls, static fn (string $u): bool => parse_url($u, PHP_URL_HOST) === $host));

        $response = Http::timeout($this->timeout)
            ->acceptJson()
            ->asJson()
            ->post($this->endpoint, [
                'host' => $host,
                'key' => $this->key,
                'keyLocation' => "{$scheme}://{$host}/{$this->key}.txt",
                'urlList' => array_slice($urls, 0, 10000),
            ]);

        // 200 = accepted, 202 = accepted pending key validation.
        return [
            'ok' => in_array($response->status(), [200, 202], true),
            'status' => $response->status(),
            'submitted' => count($urls),
        ];
    }
}
