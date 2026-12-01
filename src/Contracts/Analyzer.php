<?php

declare(strict_types=1);

namespace Triomize\LaravelSeo\Contracts;

use Triomize\LaravelSeo\Support\AnalysisContext;
use Triomize\LaravelSeo\Support\MatrixResult;
use Triomize\LaravelSeo\Support\ParsedContent;

interface Analyzer
{
    /**
     * Short matrix key: "seo", "aeo" or "geo".
     */
    public function key(): string;

    public function analyze(AnalysisContext $context, ParsedContent $content): MatrixResult;
}
