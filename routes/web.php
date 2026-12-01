<?php

use Illuminate\Support\Facades\Route;
use Triomize\LaravelSeo\Http\Controllers\AnalyzeController;
use Triomize\LaravelSeo\Http\Controllers\IndexNowKeyController;
use Triomize\LaravelSeo\Http\Controllers\LlmsTxtController;
use Triomize\LaravelSeo\Http\Controllers\RobotsTxtController;

$config = config('triomize');

Route::middleware($config['routes']['middleware'] ?? [])->group(function () use ($config): void {
    // /llms.txt
    if ($config['llms']['enabled'] ?? false) {
        Route::get('/' . ltrim($config['llms']['route'] ?? 'llms.txt', '/'), LlmsTxtController::class)
            ->name('triomize.llms');
    }

    // /robots.txt generated from config (only when you have no public/robots.txt file)
    if ($config['robots']['serve'] ?? false) {
        Route::get('/robots.txt', RobotsTxtController::class)->name('triomize.robots');
    }

    // IndexNow ownership verification: /{key}.txt must return the key
    $key = $config['indexnow']['key'] ?? null;
    if (($config['indexnow']['enabled'] ?? false) && is_string($key) && preg_match('/^[a-zA-Z0-9-]{8,128}$/', $key)) {
        Route::get('/' . $key . '.txt', IndexNowKeyController::class)->name('triomize.indexnow-key');
    }
});

// Optional "Re-analyze" endpoint used by the Blade score panel
if ($config['ui']['reanalyze']['enabled'] ?? false) {
    Route::middleware($config['ui']['reanalyze']['middleware'] ?? ['web', 'auth'])
        ->post('/' . ltrim($config['ui']['reanalyze']['route'] ?? 'triomize/analyze', '/') . '/{alias}/{id}', AnalyzeController::class)
        ->name('triomize.analyze');
}
