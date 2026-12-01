<?php

declare(strict_types=1);

namespace Triomize\LaravelSeo\Console;

use Illuminate\Console\Command;
use Triomize\LaravelSeo\Triomize;

class LlmsCommand extends Command
{
    protected $signature = 'triomize:llms {--write : Write public/llms.txt instead of printing}';

    protected $description = 'Print (or write to public/) the generated llms.txt';

    public function handle(Triomize $triomize): int
    {
        $triomize->flushLlmsCache();
        $content = $triomize->llmsTxt();

        if ($this->option('write')) {
            file_put_contents(public_path('llms.txt'), $content);
            $this->components->info('Wrote ' . public_path('llms.txt'));

            return self::SUCCESS;
        }

        $this->line($content);

        return self::SUCCESS;
    }
}
