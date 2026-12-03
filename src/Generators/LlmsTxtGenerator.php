<?php

declare(strict_types=1);

namespace Triomize\LaravelSeo\Generators;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Triomize\LaravelSeo\Support\Text;

/**
 * Builds /llms.txt (https://llmstxt.org): H1 title, blockquote summary, then link sections.
 *
 * Sections come from Eloquent models (config 'llms.sections') and static entries.
 */
final class LlmsTxtGenerator
{
    /**
     * @param  array<string, mixed>  $config  The 'llms' config block.
     * @param  callable(Model): array{title: string, url: string, description: string, author: ?string, date: ?string, noindex: bool}  $describe
     */
    public function __construct(
        private readonly array $config,
        private readonly string $siteName,
        private readonly ?string $siteDescription,
        private $describe,
    ) {
    }

    public function generate(): string
    {
        $rules = $this->config['rules'] ?? [];
        $lines = ['# ' . (($this->config['title'] ?? null) ?: $this->siteName), ''];

        $summary = ($this->config['description'] ?? null) ?: $this->siteDescription;
        if ($summary) {
            $lines[] = '> ' . trim(preg_replace('/\s+/', ' ', $summary));
            $lines[] = '';
        }

        if (! empty($this->config['preamble'])) {
            $lines[] = trim($this->config['preamble']);
            $lines[] = '';
        }

        foreach ($this->config['sections'] ?? [] as $section) {
            $entries = $this->entriesFor($section, $rules);

            if ($entries === []) {
                continue;
            }

            $lines[] = '## ' . ($section['title'] ?? ucwords(str_replace('_', ' ', Str::snake(class_basename($section['model'])))));
            array_push($lines, ...$entries);
            $lines[] = '';
        }

        foreach ($this->config['static'] ?? [] as $title => $items) {
            if ($items === []) {
                continue;
            }

            $lines[] = '## ' . $title;
            foreach ($items as $item) {
                $lines[] = $this->line($item['title'], $item['url'], $item['description'] ?? '', $rules['max_summary_words'] ?? 30);
            }
            $lines[] = '';
        }

        return rtrim(implode("\n", $lines)) . "\n";
    }

    /**
     * @param  array<string, mixed>  $section
     * @param  array<string, mixed>  $rules
     * @return list<string>
     */
    private function entriesFor(array $section, array $rules): array
    {
        $class = $section['model'] ?? null;

        if (! $class || ! is_subclass_of($class, Model::class)) {
            return [];
        }

        $query = $class::query();

        if (! empty($section['scope']) && method_exists($class, 'scope' . ucfirst($section['scope']))) {
            $query->{$section['scope']}();
        }

        $query->orderBy($section['order_by'] ?? (new $class())->getKeyName(), $section['direction'] ?? 'desc')
            ->limit((int) ($section['limit'] ?? 50));

        $entries = [];

        foreach ($query->get() as $model) {
            $d = ($this->describe)($model);

            if ($d['url'] === '' || $d['title'] === '') {
                continue;
            }

            if (($rules['exclude_noindex'] ?? true) && $d['noindex']) {
                continue;
            }

            $extra = [];
            if (($rules['include_authors'] ?? true) && $d['author']) {
                $extra[] = 'by ' . $d['author'];
            }
            if (($rules['include_dates'] ?? true) && $d['date']) {
                $extra[] = $d['date'];
            }

            $entries[] = $this->line($d['title'], $d['url'], $d['description'], $rules['max_summary_words'] ?? 30, $extra);
        }

        return $entries;
    }

    /**
     * @param  list<string>  $extra
     */
    private function line(string $title, string $url, string $description, int $maxWords, array $extra = []): string
    {
        // Keep every entry on one line and make the Markdown link impossible to break out of.
        $title = trim((string) preg_replace('/[\[\]\r\n]+/', ' ', $title));
        $url = strtr(trim($url), [' ' => '%20', '(' => '%28', ')' => '%29', '<' => '%3C', '>' => '%3E', "\r" => '', "\n" => '']);
        $text = trim((string) preg_replace('/\s+/', ' ', Text::plain($description)));

        if ($maxWords > 0 && Text::wordCount($text) > $maxWords) {
            $text = implode(' ', array_slice(Text::words($text), 0, $maxWords)) . '…';
        }

        $note = trim((string) preg_replace('/\s+/', ' ', implode(' - ', array_filter([$text, ...$extra]))));

        return "- [{$title}]({$url})" . ($note !== '' ? ': ' . $note : '');
    }
}
