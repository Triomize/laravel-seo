<?php

declare(strict_types=1);

namespace Triomize\LaravelSeo\Http\Controllers;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Triomize\LaravelSeo\Triomize;

/**
 * Re-analyzes one model. Only classes listed in config('triomize.ui.reanalyze.models')
 * are reachable, so the URL cannot be used to analyze arbitrary models.
 */
class AnalyzeController
{
    public function __invoke(Request $request, Triomize $triomize, string $alias, string $id): JsonResponse|RedirectResponse
    {
        // Fail closed: without a Gate ability any logged-in user could re-score any record.
        $ability = config('triomize.ui.reanalyze.authorize');
        abort_unless(is_string($ability) && $ability !== '', 403, 'Set triomize.ui.reanalyze.authorize to enable re-analysis.');

        $class = config("triomize.ui.reanalyze.models.{$alias}");

        abort_unless(is_string($class) && is_subclass_of($class, Model::class), 404);

        /** @var Model $model */
        $model = $class::query()->findOrFail($id);

        Gate::authorize($ability, $model);

        $report = $triomize->analyze($model);

        if ($request->expectsJson()) {
            return response()->json([
                'scores' => array_map(static fn ($m): int => $m->score, $report->matrices()),
                'average' => $report->average(),
            ]);
        }

        return back()->with('triomize.analyzed', true);
    }
}
