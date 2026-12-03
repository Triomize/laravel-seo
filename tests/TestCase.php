<?php

declare(strict_types=1);

namespace Triomize\LaravelSeo\Tests;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Orchestra\Testbench\TestCase as Orchestra;
use Triomize\LaravelSeo\Facades\Triomize;
use Triomize\LaravelSeo\Tests\Fixtures\Post;
use Triomize\LaravelSeo\TriomizeServiceProvider;

abstract class TestCase extends Orchestra
{
    protected function getPackageProviders($app): array
    {
        return [TriomizeServiceProvider::class];
    }

    protected function getPackageAliases($app): array
    {
        return ['Triomize' => Triomize::class];
    }

    protected function getEnvironmentSetUp($app): void
    {
        $app['config']->set('database.default', 'testing');
        $app['config']->set('app.url', 'https://example.test');
        $app['config']->set('app.name', 'Example');
        $app['config']->set('triomize.llms.sections', [
            ['title' => 'Articles', 'model' => Post::class, 'limit' => 10],
        ]);
    }

    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('posts', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->string('slug');
            $table->text('content');
            $table->string('excerpt')->nullable();
            $table->boolean('noindex')->default(false);
            $table->timestamps();
        });

        $migration = require __DIR__ . '/../database/migrations/create_triomize_analyses_table.php';
        $migration->up();
    }

    protected function makePost(array $attributes = []): Post
    {
        return Post::create($attributes + [
            'title' => 'What is generative engine optimization?',
            'slug' => 'what-is-geo',
            'content' => '<h2>What is GEO?</h2><p>Generative engine optimization (GEO) makes your content easy for AI assistants to cite. '
                . 'According to Princeton researchers, adding statistics and quotations raised citation rates by 40%.</p>'
                . '<h2>Why does it matter?</h2><p>Because answer engines now send real traffic to the sources they trust.</p>',
            'excerpt' => 'A short guide to generative engine optimization and how AI assistants pick sources to cite.',
        ]);
    }
}
