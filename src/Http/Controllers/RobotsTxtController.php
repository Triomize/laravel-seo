<?php

declare(strict_types=1);

namespace Triomize\LaravelSeo\Http\Controllers;

use Illuminate\Http\Response;
use Triomize\LaravelSeo\Triomize;

class RobotsTxtController
{
    public function __invoke(Triomize $triomize): Response
    {
        return response($triomize->robotsTxt(), 200, [
            'Content-Type' => 'text/plain; charset=UTF-8',
            'Cache-Control' => 'public, max-age=3600',
        ]);
    }
}
