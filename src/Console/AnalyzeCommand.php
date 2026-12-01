<?php

declare(strict_types=1);

namespace Triomize\LaravelSeo\Console;

use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Model;
use Triomize\LaravelSeo\Triomize;

class AnalyzeCommand extends Command
{
    protected $signature = 'triomize:analyze
        {model : Eloquent model class, e.g. "App\\Models\\Post"}
        {--id=* : Only these primary keys}
        {--chunk=100 : Rows per chunk}';

    protected $description = 'Analyze and store scores for every record of a HasTriomize model';

    public function handle(Triomize $triomize): int
    {
        $class = ltrim((string) $this->argument('model'), '\\');

        if (! is_subclass_of($class, Model::class)) {
            $this->components->error("[{$class}] is not an Eloquent model.");

            return self::FAILURE;
        }

        $query = $class::query();

        if ($ids = array_filter((array) $this->option('id'))) {
            $query->whereKey($ids);
        }

        $bar = $this->output->createProgressBar($query->count());
        $bar->start();

        $query->chunkById((int) $this->option('chunk'), function ($models) use ($triomize, $bar): void {
            foreach ($models as $model) {
                $triomize->analyze($model);
                $bar->advance();
            }
        });

        $bar->finish();
        $this->newLine(2);
        $this->components->info('Done.');

        return self::SUCCESS;
    }
}
