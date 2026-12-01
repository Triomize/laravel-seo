<?php

declare(strict_types=1);

namespace Triomize\LaravelSeo\Support;

use DOMDocument;
use DOMXPath;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

/**
 * Fetches a live URL and converts it into an AnalysisContext (works for any stack:
 * WordPress, Shopify, a React SSR site ... anything that returns HTML).
 *
 * JavaScript is not executed, so purely client-rendered pages are scored on their
 * server-rendered HTML only.
 */
final class UrlAuditor
{
    /**
     * @param  array<string, mixed>  $httpConfig  The 'http' config block.
     */
    /** @var list<string> curl --resolve entries pinning the validated IPs for this audit */
    private array $pinned = [];

    private bool $guard = false;

    public function __construct(private readonly array $httpConfig = [])
    {
    }

    /**
     * @param  bool  $trusted  Skip the private-network guard (CLI use).
     */
    public function context(string $url, string $focusKeyword = '', string $pageType = 'blog_post', bool $trusted = false): AnalysisContext
    {
        $url = $this->normalizeUrl($url);

        $this->guard = ! $trusted && ($this->httpConfig['block_private_hosts'] ?? true);
        $this->pinned = [];

        if ($this->guard) {
            $this->pinned = $this->assertPublicHost($url);
        }

        // Redirects are followed by hand so every hop is validated and its IP pinned, and so
        // robots.txt / llms.txt / sitemap are read from the final (canonical) host.
        [$response, $finalUrl] = $this->fetchPage($url);

        if (! $response->successful()) {
            throw new RuntimeException("Could not fetch {$finalUrl} (HTTP {$response->status()}).");
        }

        $html = $response->body();

        $doc = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="utf-8" ?>' . $html, LIBXML_NOWARNING | LIBXML_NOERROR | LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        $xpath = new DOMXPath($doc);

        $meta = fn (string $attr, string $name): string => trim((string) $xpath
            ->evaluate("string(//meta[translate(@{$attr},'ABCDEFGHIJKLMNOPQRSTUVWXYZ','abcdefghijklmnopqrstuvwxyz')='{$name}']/@content)"));

        $title = trim((string) $xpath->evaluate('string(//title)'));
        $h1 = trim(preg_replace('/\s+/', ' ', (string) $xpath->evaluate('string((//h1)[1])')));
        $robotsMeta = strtolower($meta('name', 'robots'));
        $canonical = trim((string) $xpath->evaluate("string(//link[@rel='canonical']/@href)"));
        $viewport = $meta('name', 'viewport') !== '';
        $image = $meta('property', 'og:image');
        $author = $meta('name', 'author');
        $published = $meta('property', 'article:published_time');
        $modified = $meta('property', 'article:modified_time');

        $ld = $this->jsonLd($xpath);

        $origin = $this->origin($finalUrl);
        $robots = $this->fetchText($origin . '/robots.txt');
        $llms = $this->fetchText($origin . '/llms.txt');

        $sitemap = $robots !== null && preg_match('/^\s*sitemap\s*:/im', $robots) === 1;
        if (! $sitemap) {
            $sitemap = $this->exists($origin . '/sitemap.xml');
        }

        $hasOrg = $ld['organization'];
        $brand = $ld['organization_name'] ?? null;

        return new AnalysisContext(
            html: $this->mainContent($doc, $xpath),
            title: $title,
            pageTitle: $h1 !== '' ? $h1 : $title,
            metaDescription: $meta('name', 'description'),
            focusKeyword: $focusKeyword,
            pageType: $pageType,
            url: $finalUrl,
            slug: basename(rtrim((string) parse_url($finalUrl, PHP_URL_PATH), '/')),
            noindex: str_contains($robotsMeta, 'noindex'),
            canonical: $canonical !== '' ? $canonical : null,
            hasViewport: $viewport,
            sitemapAvailable: $sitemap,
            robotsTxt: $robots,
            llmsTxtActive: $llms !== null && trim($llms) !== '',
            hasFeaturedImage: $image !== '',
            featuredImageAlt: null,
            brandName: $brand,
            organizationSchema: $hasOrg,
            articleSchema: $ld['article'],
            authorName: $author !== '' ? $author : ($ld['author'] ?? ''),
            authorBoxActive: ($author !== '' || ($ld['author'] ?? '') !== ''),
            publishedAt: $published !== '' ? (date_create_immutable($published) ?: null) : ($ld['date_published'] ?? null),
            modifiedAt: $modified !== '' ? (date_create_immutable($modified) ?: null) : ($ld['date_modified'] ?? null),
            imageUrl: $image !== '' ? $image : null,
        );
    }

    private function client(): \Illuminate\Http\Client\PendingRequest
    {
        // allow_redirects is off: see fetchPage().
        $options = ['allow_redirects' => false];

        // Pin the IPs validated for the current host so cURL cannot resolve it a second time (DNS rebinding).
        if ($this->pinned !== [] && defined('CURLOPT_RESOLVE')) {
            $options['curl'] = [CURLOPT_RESOLVE => $this->pinned];
        }

        return Http::timeout((int) ($this->httpConfig['timeout'] ?? 15))
            ->withUserAgent((string) ($this->httpConfig['user_agent'] ?? 'TriomizeBot/1.0'))
            ->withHeaders(['Accept' => 'text/html,application/xhtml+xml'])
            ->withOptions($options);
    }

    /**
     * GET with up to 5 manually followed redirects. Each hop is validated against the SSRF guard and
     * gets its own pinned IP. Returns the last response and the URL it came from.
     *
     * @return array{0: \Illuminate\Http\Client\Response, 1: string}
     */
    private function fetchPage(string $url): array
    {
        for ($hop = 0; $hop <= 5; $hop++) {
            if (! in_array(strtolower((string) parse_url($url, PHP_URL_SCHEME)), ['http', 'https'], true)) {
                throw new InvalidArgumentException("Refusing to fetch [{$url}].");
            }

            if ($this->guard) {
                $this->pinned = $this->assertPublicHost($url);
            }

            $response = $this->client()->get($url);
            $location = $response->header('Location');

            if ($response->status() >= 300 && $response->status() < 400 && $location !== '') {
                $url = $this->resolveLocation($url, $location);

                continue;
            }

            return [$response, $url];
        }

        throw new RuntimeException('Too many redirects.');
    }

    private function resolveLocation(string $base, string $location): string
    {
        if (preg_match('#^[a-z][a-z0-9+.-]*:#i', $location)) {
            return $location;
        }

        $origin = $this->origin($base);

        if (str_starts_with($location, '//')) {
            return (parse_url($base, PHP_URL_SCHEME) ?: 'https') . ':' . $location;
        }

        if (str_starts_with($location, '/')) {
            return $origin . $location;
        }

        $dir = rtrim(dirname((string) (parse_url($base, PHP_URL_PATH) ?: '/')), '/');

        return $origin . $dir . '/' . $location;
    }

    private function normalizeUrl(string $url): string
    {
        $url = trim($url);

        if (! preg_match('#^https?://#i', $url)) {
            $url = 'https://' . $url;
        }

        if (! filter_var($url, FILTER_VALIDATE_URL) || ! parse_url($url, PHP_URL_HOST)) {
            throw new InvalidArgumentException("Invalid URL [{$url}].");
        }

        return $url;
    }

    private function origin(string $url): string
    {
        $p = parse_url($url);

        return ($p['scheme'] ?? 'https') . '://' . $p['host'] . (isset($p['port']) ? ':' . $p['port'] : '');
    }

    /**
     * SSRF guard: refuse hosts that resolve (A or AAAA) to private, loopback, link-local or reserved addresses.
     *
     * @return list<string>  curl --resolve entries for the validated addresses (used to pin DNS).
     */
    private function assertPublicHost(string $url): array
    {
        $host = (string) parse_url($url, PHP_URL_HOST);
        $scheme = strtolower((string) (parse_url($url, PHP_URL_SCHEME) ?: 'https'));

        if (! in_array($scheme, ['http', 'https'], true) || $host === '') {
            throw new InvalidArgumentException("Refusing to fetch [{$url}].");
        }

        $port = (int) (parse_url($url, PHP_URL_PORT) ?: ($scheme === 'https' ? 443 : 80));
        $bare = trim($host, '[]');

        $ips = filter_var($bare, FILTER_VALIDATE_IP) ? [$bare] : $this->resolve($bare);

        if ($ips === []) {
            throw new InvalidArgumentException("Could not resolve host [{$host}].");
        }

        foreach ($ips as $ip) {
            if (! $this->isPublicIp($ip)) {
                throw new InvalidArgumentException("Refusing to fetch private or reserved address for [{$host}].");
            }
        }

        if (filter_var($bare, FILTER_VALIDATE_IP)) {
            return [];
        }

        return array_map(
            static fn (string $ip): string => "{$bare}:{$port}:" . (str_contains($ip, ':') ? "[{$ip}]" : $ip),
            $ips
        );
    }

    /**
     * @return list<string>
     */
    private function resolve(string $host): array
    {
        $ips = [];

        foreach (@dns_get_record($host, DNS_A | DNS_AAAA) ?: [] as $record) {
            $ip = $record['ip'] ?? $record['ipv6'] ?? null;
            if (is_string($ip)) {
                $ips[] = $ip;
            }
        }

        return $ips !== [] ? array_values(array_unique($ips)) : (gethostbynamel($host) ?: []);
    }

    private function isPublicIp(string $ip): bool
    {
        // IPv4-mapped IPv6 (::ffff:127.0.0.1) must be judged as the IPv4 address it wraps.
        if (preg_match('/^::ffff:(\d{1,3}(?:\.\d{1,3}){3})$/i', $ip, $m)) {
            $ip = $m[1];
        }

        return (bool) filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE);
    }

    private function fetchText(string $url): ?string
    {
        try {
            $r = $this->client()->timeout(8)->get($url);

            return $r->successful() ? $r->body() : null;
        } catch (Throwable) {
            return null;
        }
    }

    private function exists(string $url): bool
    {
        try {
            return $this->client()->timeout(8)->head($url)->successful();
        } catch (Throwable) {
            return false;
        }
    }

    private function mainContent(DOMDocument $doc, DOMXPath $xpath): string
    {
        $node = $xpath->query('//article')->item(0)
            ?? $xpath->query('//main')->item(0)
            ?? $xpath->query("//*[@role='main']")->item(0)
            ?? $doc->getElementsByTagName('body')->item(0);

        if ($node === null) {
            return '';
        }

        $clone = $node->cloneNode(true);
        $holder = new DOMDocument();
        $holder->appendChild($holder->importNode($clone, true));
        $html = (string) $holder->saveHTML();

        // Navigation chrome and non-content blocks distort word counts and link ratios.
        return (string) preg_replace('#<(script|style|noscript|nav|header|footer|aside|form|svg|iframe)\b[^>]*>.*?</\1>#is', '', $html);
    }

    /**
     * @return array{organization: bool, organization_name: ?string, article: bool, author: ?string, date_published: ?\DateTimeImmutable, date_modified: ?\DateTimeImmutable}
     */
    private function jsonLd(DOMXPath $xpath): array
    {
        $out = ['organization' => false, 'organization_name' => null, 'article' => false, 'author' => null, 'date_published' => null, 'date_modified' => null];

        foreach ($xpath->query("//script[@type='application/ld+json']") as $script) {
            $data = json_decode($script->textContent, true);

            if (! is_array($data)) {
                continue;
            }

            $nodes = $data['@graph'] ?? (array_is_list($data) ? $data : [$data]);

            foreach ($nodes as $node) {
                if (! is_array($node)) {
                    continue;
                }

                $types = array_map('strtolower', (array) ($node['@type'] ?? []));

                if (array_intersect($types, ['organization', 'localbusiness', 'corporation', 'website'])) {
                    $out['organization'] = $out['organization'] || in_array('organization', $types, true) || in_array('corporation', $types, true);
                    $out['organization_name'] ??= is_string($node['name'] ?? null) ? $node['name'] : null;
                }

                if (array_intersect($types, ['article', 'blogposting', 'newsarticle'])) {
                    $out['article'] = true;
                    $author = $node['author'] ?? null;
                    $out['author'] ??= is_array($author) ? ($author['name'] ?? ($author[0]['name'] ?? null)) : (is_string($author) ? $author : null);
                    $out['date_published'] ??= isset($node['datePublished']) ? (date_create_immutable((string) $node['datePublished']) ?: null) : null;
                    $out['date_modified'] ??= isset($node['dateModified']) ? (date_create_immutable((string) $node['dateModified']) ?: null) : null;
                }
            }
        }

        return $out;
    }
}
