<?php

declare(strict_types=1);

namespace Triomize\LaravelSeo\Http\Controllers;

use Illuminate\Http\Response;
use Triomize\LaravelSeo\Triomize;

class LlmsTxtController
{
    public function __invoke(Triomize $triomize): Response
    {
        return response($triomize->llmsTxt(), 200, [
            'Content-Type' => 'text/plain; charset=UTF-8',
            'Cache-Control' => 'public, max-age=3600',
            'X-Robots-Tag' => 'noindex',
        ]);
    }
}
