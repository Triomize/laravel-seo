<?php

declare(strict_types=1);

namespace Triomize\LaravelSeo\Tests\Feature;

use Illuminate\Support\Facades\Http;
use Triomize\LaravelSeo\Tests\TestCase;

class RoutesAndCommandsTest extends TestCase
{
    protected function getEnvironmentSetUp($app): void
    {
        parent::getEnvironmentSetUp($app);

        $app['config']->set('triomize.indexnow.enabled', true);
        $app['config']->set('triomize.indexnow.key', 'abcdef1234567890abcdef1234567890');
        $app['config']->set('triomize.robots.serve', true);
    }

    public function test_llms_txt_is_served_and_lists_models(): void
    {
        $this->makePost();

        $this->get('/llms.txt')
            ->assertOk()
            ->assertHeader('Content-Type', 'text/plain; charset=UTF-8')
            ->assertSee('# Example', false)
            ->assertSee('what-is-geo', false);
    }

    public function test_indexnow_key_file_is_served(): void
    {
        $this->get('/abcdef1234567890abcdef1234567890.txt')
            ->assertOk()
            ->assertSee('abcdef1234567890abcdef1234567890', false);
    }

    public function test_robots_txt_is_served_when_enabled(): void
    {
        $this->get('/robots.txt')->assertOk()->assertSee('User-agent: GPTBot', false);
    }

    public function test_indexnow_command_posts_to_the_endpoint(): void
    {
        Http::fake(['api.indexnow.org/*' => Http::response('', 200)]);

        $this->artisan('triomize:indexnow', ['urls' => ['https://example.test/a']])->assertExitCode(0);

        Http::assertSent(fn ($request) => $request['host'] === 'example.test'
            && $request['key'] === 'abcdef1234567890abcdef1234567890'
            && $request['urlList'] === ['https://example.test/a']);
    }

    public function test_audit_command_scores_a_url(): void
    {
        Http::fake([
            'example.test/robots.txt' => Http::response("User-agent: *\nAllow: /\nSitemap: https://example.test/sitemap.xml", 200),
            'example.test/llms.txt' => Http::response('', 404),
            'example.test/*' => Http::response('<html><head><title>GEO guide</title><meta name="description" content="A guide to GEO."><meta name="viewport" content="width=device-width"></head>'
                . '<body><article><h1>GEO guide</h1><p>GEO is generative engine optimization.</p></article></body></html>', 200),
        ]);

        $this->artisan('triomize:audit', ['url' => 'https://example.test/geo', '--keyword' => 'geo', '--json' => true])
            ->assertExitCode(0);
    }

    public function test_blade_panel_renders_stored_scores(): void
    {
        $post = $this->makePost();
        $post->analyzeSeo();

        if (! method_exists($this->app['blade.compiler'], 'render')) {
            $this->markTestSkipped('Blade::render() needs a newer Laravel 8 release.');
        }

        $html = $this->app['blade.compiler']->render('<x-triomize::score-panel :model="$post" />', ['post' => $post]);

        $this->assertStringContainsString('Triomize score', $html);
        $this->assertStringContainsString('data-tmz-tab="seo"', $html);
    }

    public function test_reanalyze_endpoint_is_not_registered_by_default(): void
    {
        $this->post('/triomize/analyze/post/1')->assertNotFound();
    }
}
