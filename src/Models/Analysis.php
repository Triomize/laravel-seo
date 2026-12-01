<?php

declare(strict_types=1);

namespace Triomize\LaravelSeo\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * One stored analysis per analyzable model (polymorphic).
 *
 * @property int $id
 * @property string $analyzable_type
 * @property int|string $analyzable_id
 * @property ?string $focus_keyword
 * @property string $page_type
 * @property ?int $seo_score
 * @property ?int $aeo_score
 * @property ?int $geo_score
 * @property ?array $seo_checks
 * @property ?array $aeo_checks
 * @property ?array $geo_checks
 * @property ?array $settings
 * @property ?int $last_word_count
 * @property ?\Illuminate\Support\Carbon $last_substantive_update_at
 * @property ?\Illuminate\Support\Carbon $scored_at
 */
class Analysis extends Model
{
    protected $guarded = [];

    protected $casts = [
        'seo_checks' => 'array',
        'aeo_checks' => 'array',
        'geo_checks' => 'array',
        'settings' => 'array',
        'last_substantive_update_at' => 'datetime',
        'scored_at' => 'datetime',
    ];

    public function getTable(): string
    {
        return config('triomize.database.table', 'triomize_analyses');
    }

    public function getConnectionName(): ?string
    {
        return config('triomize.database.connection') ?: parent::getConnectionName();
    }

    public function analyzable(): MorphTo
    {
        return $this->morphTo();
    }

    public function score(string $matrix): ?int
    {
        return $this->{$matrix . '_score'};
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function checks(string $matrix): array
    {
        return $this->{$matrix . '_checks'} ?? [];
    }

    public function average(): ?int
    {
        $scores = array_filter(
            [$this->seo_score, $this->aeo_score, $this->geo_score],
            static fn ($s): bool => $s !== null
        );

        return $scores === [] ? null : (int) round(array_sum($scores) / count($scores));
    }

    public function setting(string $key, mixed $default = null): mixed
    {
        return data_get($this->settings ?? [], $key, $default);
    }
}
