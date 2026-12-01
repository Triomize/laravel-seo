<?php

declare(strict_types=1);

namespace Triomize\LaravelSeo\Console;

use Illuminate\Console\Command;
use Throwable;
use Triomize\LaravelSeo\Support\MatrixResult;
use Triomize\LaravelSeo\Triomize;

class AuditCommand extends Command
{
    protected $signature = 'triomize:audit
        {url : Page to audit (any website, any stack)}
        {--keyword= : Focus keyword to score against}
        {--type=blog_post : Page type (blog_post, faq_page, homepage, about_page, landing_page, service_page, news_press, product_page, how_to_guide)}
        {--matrix=* : Limit to seo, aeo and/or geo}
        {--failing : Only list checks that did not earn full points}
        {--min-score= : Exit with code 1 if any matrix scores below this (for CI)}
        {--json : Output the full report as JSON}';

    protected $description = 'Fetch a URL and score it for SEO, AEO and GEO';

    public function handle(Triomize $triomize): int
    {
        $matrices = array_values(array_filter((array) $this->option('matrix'))) ?: null;

        try {
            // The command runs on your own machine, so the private-network guard is skipped.
            $report = $triomize->audit(
                (string) $this->argument('url'),
                (string) $this->option('keyword'),
                $matrices,
                (string) $this->option('type'),
                trusted: true,
            );
        } catch (Throwable $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }

        if ($this->option('json')) {
            $this->line((string) json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        } else {
            $this->render($report->matrices(), $report->wordCount, $report->average(), $triomize->thresholds());
        }

        $min = $this->option('min-score');

        if ($min !== null && $min !== '') {
            foreach ($report->matrices() as $matrix) {
                if ($matrix->score < (int) $min) {
                    return self::FAILURE;
                }
            }
        }

        return self::SUCCESS;
    }

    /**
     * @param  array<string, MatrixResult>  $matrices
     * @param  array<string, int>  $thresholds
     */
    private function render(array $matrices, int $words, int $average, array $thresholds): void
    {
        $this->newLine();
        $this->line("  <options=bold>Triomize audit</>  ({$words} words)");
        $this->newLine();

        foreach ($matrices as $key => $matrix) {
            $color = match ($matrix->grade($thresholds)) {
                'good' => 'green',
                'average' => 'yellow',
                default => 'red',
            };

            $note = $matrix->gated ? ' (capped by a blocking rule)' : '';
            $this->line(sprintf('  <fg=%s;options=bold>%-4s %3d / 100</>%s  <fg=gray>%d checks</>', $color, strtoupper($key), $matrix->score, $note, $matrix->scoredCheckCount()));
        }

        $this->newLine();

        foreach ($matrices as $key => $matrix) {
            $rows = [];

            foreach ($this->option('failing') ? $matrix->failing() : $matrix->checks as $id => $check) {
                $status = ! empty($check['informational']) ? 'info' : match (true) {
                    ($check['passed'] ?? false) === true => 'pass',
                    ($check['passed'] ?? false) === 'partial' => 'part',
                    default => 'fail',
                };

                $rows[] = [
                    $status,
                    $id,
                    ($check['points'] ?? 0) . '/' . ($check['max_points'] ?? 0),
                    mb_strimwidth((string) ($check['message'] ?? ''), 0, 90, '…'),
                ];
            }

            if ($rows === []) {
                continue;
            }

            $this->line('  <options=bold>' . strtoupper($key) . '</>');
            $this->table(['', 'Check', 'Pts', 'Result'], $rows);
        }

        $this->line("  Average: <options=bold>{$average}</>");
        $this->newLine();
    }
}
