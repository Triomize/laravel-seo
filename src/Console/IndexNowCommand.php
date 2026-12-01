<?php

declare(strict_types=1);

namespace Triomize\LaravelSeo\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Throwable;
use Triomize\LaravelSeo\Generators\IndexNowClient;
use Triomize\LaravelSeo\Triomize;

class IndexNowCommand extends Command
{
    protected $signature = 'triomize:indexnow
        {urls?* : URLs to submit}
        {--generate-key : Print a new IndexNow key}
        {--sitemap= : Submit every <loc> found in this sitemap URL}';

    protected $description = 'Submit URLs to IndexNow (Bing, Yandex, Naver, Seznam ...)';

    public function handle(Triomize $triomize): int
    {
        if ($this->option('generate-key')) {
            $key = IndexNowClient::generateKey();
            $this->line($key);
            $this->components->info("Add to .env:  TRIOMIZE_INDEXNOW_ENABLED=true  TRIOMIZE_INDEXNOW_KEY={$key}");
            $this->components->info("The key file is then served at /{$key}.txt automatically.");

            return self::SUCCESS;
        }

        $urls = array_values(array_filter((array) $this->argument('urls')));

        if ($sitemap = $this->option('sitemap')) {
            try {
                $xml = Http::timeout(15)->get((string) $sitemap)->throw()->body();
            } catch (Throwable $e) {
                $this->components->error('Could not read sitemap: ' . $e->getMessage());

                return self::FAILURE;
            }

            preg_match_all('#<loc>\s*(.*?)\s*</loc>#i', $xml, $m);
            array_push($urls, ...array_map('html_entity_decode', $m[1]));
        }

        if ($urls === []) {
            $this->components->error('Give at least one URL, or use --sitemap.');

            return self::FAILURE;
        }

        try {
            $result = $triomize->indexNow()->submit($urls);
        } catch (Throwable $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }

        $result['ok']
            ? $this->components->info("Submitted {$result['submitted']} URL(s) (HTTP {$result['status']}).")
            : $this->components->error("IndexNow responded with HTTP {$result['status']}.");

        return $result['ok'] ? self::SUCCESS : self::FAILURE;
    }
}
