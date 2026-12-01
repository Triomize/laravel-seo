<?php

declare(strict_types=1);

namespace Triomize\LaravelSeo\Traits;

use Illuminate\Database\Eloquent\Relations\MorphOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Triomize\LaravelSeo\Jobs\SubmitToIndexNow;
use Triomize\LaravelSeo\Models\Analysis;
use Triomize\LaravelSeo\Support\AnalysisContext;
use Triomize\LaravelSeo\Support\Report;
use Triomize\LaravelSeo\Triomize;

/**
 * Add SEO / AEO / GEO analysis to any Eloquent model.
 *
 *     class Post extends Model { use HasTriomize; }
 *
 *     $report = $post->analyzeSeo();        // runs the three matrices and stores them
 *     $post->triomizeScore('geo');          // 78
 *
 * Optional model hooks (plain methods you may define):
 *   triomizeUrl(): string                 public URL of the model
 *   triomizeAttributes(): array           AnalysisContext overrides
 *
 * @mixin \Illuminate\Database\Eloquent\Model
 */
trait HasTriomize
{
    public static function bootHasTriomize(): void
    {
        static::deleted(static function ($model): void {
            $soft = in_array(SoftDeletes::class, class_uses_recursive($model), true);

            if (! $soft || $model->isForceDeleting()) {
                $model->triomize()->delete();
            }

            app(Triomize::class)->flushLlmsCache();
        });

        static::saved(static function ($model): void {
            $config = (array) config('triomize');

            if ($config['llms']['auto_flush'] ?? true) {
                app(Triomize::class)->flushLlmsCache();
            }

            if (($config['indexnow']['enabled'] ?? false) && ($config['indexnow']['auto_submit'] ?? false)) {
                $url = app(Triomize::class)->urlFor($model);

                if ($url !== '') {
                    $job = SubmitToIndexNow::dispatch([$url]);

                    if (! empty($config['indexnow']['queue'])) {
                        $job->onQueue($config['indexnow']['queue']);
                    }
                }
            }
        });
    }

    public function triomize(): MorphOne
    {
        return $this->morphOne(Analysis::class, 'analyzable');
    }

    /**
     * Score the model now and store the result.
     *
     * @param  array<string, mixed>  $overrides  AnalysisContext attributes for this run only.
     */
    public function analyzeSeo(array $overrides = [], bool $persist = true): Report
    {
        $report = app(Triomize::class)->analyze($this, $persist, $overrides);
        $this->unsetRelation('triomize');

        return $report;
    }

    /**
     * Stored score for 'seo', 'aeo' or 'geo' (or 'average'); null when never analyzed.
     */
    public function triomizeScore(string $matrix = 'seo'): ?int
    {
        $analysis = $this->triomize;

        if ($analysis === null) {
            return null;
        }

        return $matrix === 'average' ? $analysis->average() : $analysis->score($matrix);
    }

    /**
     * Stored check rows for a matrix.
     *
     * @return array<string, array<string, mixed>>
     */
    public function triomizeChecks(string $matrix = 'seo'): array
    {
        return $this->triomize?->checks($matrix) ?? [];
    }

    /**
     * Set the per-model inputs: focus_keyword, page_type, plus settings such as
     * supporting_keywords, faq, aeo_questions, seo_title, meta_description, noindex, canonical.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function setTriomize(array $attributes): Analysis
    {
        $columns = array_intersect_key($attributes, array_flip(['focus_keyword', 'page_type']));
        $settings = array_diff_key($attributes, $columns);

        $analysis = $this->triomize ?? new Analysis();

        if ($settings !== []) {
            $columns['settings'] = array_replace($analysis->settings ?? [], $settings);
        }

        if (! $analysis->exists) {
            $analysis = $this->triomize()->create($columns);
        } else {
            $analysis->update($columns);
        }

        $this->unsetRelation('triomize');

        return $analysis;
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    public function triomizeContext(array $overrides = []): AnalysisContext
    {
        return app(Triomize::class)->contextFor($this, $overrides);
    }

    /**
     * Ready-to-print JSON-LD script tag.
     */
    public function triomizeSchema(): string
    {
        return app(Triomize::class)->schemaFor($this);
    }

    /**
     * Scope: models scoring at least $min on a matrix.
     */
    public function scopeTriomizeScoreAtLeast($query, int $min, string $matrix = 'seo')
    {
        return $query->whereHas('triomize', static fn ($q) => $q->where($matrix . '_score', '>=', $min));
    }
}
