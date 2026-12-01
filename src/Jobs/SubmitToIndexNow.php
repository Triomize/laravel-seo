<?php

declare(strict_types=1);

namespace Triomize\LaravelSeo\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Triomize\LaravelSeo\Triomize;

class SubmitToIndexNow implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 3;

    public int $backoff = 60;

    /**
     * @param  list<string>  $urls
     */
    public function __construct(public array $urls)
    {
    }

    public function handle(Triomize $triomize): void
    {
        $triomize->indexNow()->submit($this->urls);
    }
}
