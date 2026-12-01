<?php

declare(strict_types=1);

namespace Triomize\LaravelSeo\Facades;

use Illuminate\Support\Facades\Facade;

/**
 * @method static \Triomize\LaravelSeo\Support\Report analyze(\Illuminate\Database\Eloquent\Model $model, bool $persist = true, array $overrides = [])
 * @method static \Triomize\LaravelSeo\Support\Report analyzeContext(\Triomize\LaravelSeo\Support\AnalysisContext $context, ?array $matrices = null)
 * @method static \Triomize\LaravelSeo\Support\Report audit(string $url, string $focusKeyword = '', ?array $matrices = null, string $pageType = 'blog_post', bool $trusted = false)
 * @method static string schemaFor(\Illuminate\Database\Eloquent\Model $model)
 * @method static string llmsTxt()
 * @method static string robotsTxt()
 * @method static void flushLlmsCache()
 * @method static \Triomize\LaravelSeo\Generators\IndexNowClient indexNow()
 * @method static \Triomize\LaravelSeo\Engine engine()
 * @method static array thresholds()
 *
 * @see \Triomize\LaravelSeo\Triomize
 */
class Triomize extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return \Triomize\LaravelSeo\Triomize::class;
    }
}
