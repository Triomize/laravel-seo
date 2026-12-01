<?php

declare(strict_types=1);

namespace Triomize\LaravelSeo\Http\Controllers;

use Illuminate\Http\Response;

class IndexNowKeyController
{
    public function __invoke(): Response
    {
        return response((string) config('triomize.indexnow.key'), 200, [
            'Content-Type' => 'text/plain; charset=UTF-8',
        ]);
    }
}
