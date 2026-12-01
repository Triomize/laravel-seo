<?php

declare(strict_types=1);

namespace Triomize\LaravelSeo\View\Components;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Component;
use Illuminate\View\View;
use Triomize\LaravelSeo\Models\Analysis;
use Triomize\LaravelSeo\Triomize;

/**
 * <x-triomize::score-panel :model="$post" />
 *
 * Props:
 *   model        Eloquent model using HasTriomize
 *   matrices     e.g. ['seo', 'geo'] (default: those enabled in config)
 *   analyze      run an analysis on the fly when none is stored yet
 *   details      show the per-check list (default true)
 *   failing-only list only checks that lost points
 */
class ScorePanel extends Component
{
    private const LABELS = ['seo' => 'SEO', 'aeo' => 'AEO', 'geo' => 'GEO'];

    /** @var array<string, array<string, mixed>> */
    public array $panels = [];

    public ?int $average = null;

    public ?string $scoredAt = null;

    public ?string $reanalyzeUrl = null;

    public string $uid;

    public ?string $nonce;

    public string $css = '';

    public string $js = '';

    /**
     * @param  list<string>|null  $matrices
     */
    public function __construct(
        public Model $model,
        public ?array $matrices = null,
        public bool $analyze = false,
        public bool $details = true,
        public bool $failingOnly = false,
    ) {
        $triomize = app(Triomize::class);
        $this->uid = 'tmz-' . substr(md5($model::class . $model->getKey()), 0, 8);
        $this->nonce = config('triomize.ui.csp_nonce');

        /** @var Analysis|null $analysis */
        $analysis = $model->exists ? $model->triomize()->first() : null;

        if ($analysis === null && $analyze) {
            $triomize->analyze($model, persist: $model->exists);
            $analysis = $model->exists ? $model->triomize()->first() : null;
        }

        $thresholds = $triomize->thresholds();
        $matrices = $this->matrices ?? $triomize->matrices();

        if ($analysis !== null) {
            foreach ($matrices as $key) {
                $score = $analysis->score($key);

                if ($score === null) {
                    continue;
                }

                $checks = $analysis->checks($key);

                $this->panels[$key] = [
                    'label' => self::LABELS[$key] ?? strtoupper($key),
                    'score' => $score,
                    'grade' => $score >= ($thresholds['good'] ?? 75) ? 'good' : ($score >= ($thresholds['average'] ?? 50) ? 'average' : 'poor'),
                    'checks' => $this->rows($checks),
                ];
            }

            $this->average = $analysis->average();
            $this->scoredAt = $analysis->scored_at?->diffForHumans();
        }

        $this->reanalyzeUrl = $this->resolveReanalyzeUrl($model);

        $this->css = (string) file_get_contents(__DIR__ . '/../../../resources/css/triomize.css');
        $this->js = (string) file_get_contents(__DIR__ . '/../../../resources/js/triomize.js');
    }

    public function render(): View
    {
        return view('triomize::components.score-panel');
    }

    /**
     * @param  array<string, array<string, mixed>>  $checks
     * @return list<array{id: string, state: string, points: int, max: int, message: string, tooltip: string}>
     */
    private function rows(array $checks): array
    {
        $rows = [];

        foreach ($checks as $id => $check) {
            $info = ! empty($check['informational']);
            $penalty = ! empty($check['is_penalty']);
            $points = (int) ($check['points'] ?? 0);
            $max = (int) ($check['max_points'] ?? 0);

            $state = match (true) {
                $info => 'info',
                $penalty => 'fail',
                ($check['passed'] ?? false) === true => 'pass',
                ($check['passed'] ?? false) === 'partial' => 'partial',
                default => 'fail',
            };

            if ($this->failingOnly && ($state === 'pass' || $state === 'info')) {
                continue;
            }

            $rows[] = [
                'id' => (string) $id,
                'state' => $state,
                'points' => $points,
                'max' => $max,
                'message' => (string) ($check['message'] ?? ''),
                'tooltip' => (string) ($check['tooltip'] ?? ''),
            ];
        }

        // Problems first, then partial, pass, info.
        $order = ['fail' => 0, 'partial' => 1, 'pass' => 2, 'info' => 3];
        usort($rows, static fn (array $a, array $b): int => $order[$a['state']] <=> $order[$b['state']]);

        return $rows;
    }

    private function resolveReanalyzeUrl(Model $model): ?string
    {
        if (! config('triomize.ui.reanalyze.enabled') || ! $model->exists || ! Route::has('triomize.analyze')) {
            return null;
        }

        $alias = array_search($model::class, (array) config('triomize.ui.reanalyze.models', []), true);

        return is_string($alias) ? route('triomize.analyze', ['alias' => $alias, 'id' => $model->getKey()]) : null;
    }
}
