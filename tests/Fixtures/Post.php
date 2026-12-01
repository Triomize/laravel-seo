<?php

declare(strict_types=1);

namespace Triomize\LaravelSeo\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;
use Triomize\LaravelSeo\Traits\HasTriomize;

class Post extends Model
{
    use HasTriomize;

    protected $table = 'posts';

    protected $guarded = [];

    protected $casts = ['noindex' => 'boolean'];
}
