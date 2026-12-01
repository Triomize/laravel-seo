<?php

declare(strict_types=1);

namespace Triomize\LaravelSeo\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Triomize\LaravelSeo\Analyzers\RobotsAnalyzer;
use Triomize\LaravelSeo\Engine;
use Triomize\LaravelSeo\Generators\LlmsTxtGenerator;
use Triomize\LaravelSeo\Generators\RobotsTxtGenerator;
use Triomize\LaravelSeo\Generators\SchemaGenerator;
use Triomize\LaravelSeo\Support\AnalysisContext;

class EngineTest extends TestCase
{
    private function context(array $extra = []): AnalysisContext
    {
        return AnalysisContext::make($extra + [
            'html' => '<h2>What is GEO?</h2><p>GEO is generative engine optimization for AI answers.</p><h2>Why does it matter?</h2><p>AI answers cite sources.</p>',
            'title' => 'GEO guide',
            'url' => 'https://example.com/geo',
            'focusKeyword' => 'geo',
            'metaDescription' => 'A guide to GEO.',
        ]);
    }

    public function test_it_scores_all_three_matrices_between_0_and_100(): void
    {
        $report = (new Engine())->analyze($this->context());

        foreach (['seo', 'aeo', 'geo'] as $key) {
            $this->assertGreaterThanOrEqual(0, $report->get($key)->score);
            $this->assertLessThanOrEqual(100, $report->get($key)->score);
        }
    }

    public function test_noindex_caps_aeo_at_40(): void
    {
        $result = (new Engine())->analyzeMatrix($this->context(['noindex' => true]), 'aeo');

        $this->assertTrue($result->gated);
        $this->assertLessThanOrEqual(40, $result->score);
    }

    public function test_blocking_ai_crawlers_caps_geo_at_40(): void
    {
        $robots = "User-agent: GPTBot\nDisallow: /\n\nUser-agent: ClaudeBot\nDisallow: /\n";
        $result = (new Engine())->analyzeMatrix($this->context(['robotsTxt' => $robots]), 'geo');

        $this->assertTrue($result->gated);
        $this->assertLessThanOrEqual(40, $result->score);
    }

    public function test_disabled_checks_are_removed_and_score_is_rescaled(): void
    {
        $with = (new Engine())->analyzeMatrix($this->context(), 'seo');
        $without = (new Engine(disabled: ['seo_toc']))->analyzeMatrix($this->context(), 'seo');

        $this->assertArrayNotHasKey('seo_toc', $without->checks);
        $this->assertSame($with->scoredCheckCount() - 1, $without->scoredCheckCount());
    }

    public function test_unknown_matrix_is_rejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        (new Engine())->analyze($this->context(), ['nope']);
    }

    public function test_robots_analyzer_detects_blanket_disallow(): void
    {
        $result = (new RobotsAnalyzer())->check("User-agent: *\nDisallow: /\n");

        $this->assertTrue($result['blanket_disallow']);
    }

    public function test_schema_contains_article_and_faq(): void
    {
        $json = (new SchemaGenerator([], ['name' => 'Example', 'url' => 'https://example.com']))->toJsonLd($this->context());

        $this->assertStringContainsString('"@type":"BlogPosting"', $json);
        $this->assertStringContainsString('"@type":"FAQPage"', $json);
    }

    public function test_schema_escapes_script_terminators(): void
    {
        $json = (new SchemaGenerator())->toJsonLd($this->context(['title' => '</script><b>x']));

        $this->assertSame(1, substr_count($json, '</script>'));
    }

    public function test_robots_generator_welcomes_ai_crawlers(): void
    {
        $txt = (new RobotsTxtGenerator(['allow_ai_crawlers' => ['GPTBot']], 'https://example.com'))->generate();

        $this->assertStringContainsString("User-agent: GPTBot\nAllow: /", $txt);
        $this->assertStringContainsString('Sitemap: https://example.com/sitemap.xml', $txt);
    }

    public function test_llms_txt_renders_static_sections(): void
    {
        $generator = new LlmsTxtGenerator(
            ['static' => ['Docs' => [['title' => 'Start', 'url' => 'https://example.com/docs', 'description' => 'Begin here']]]],
            'Example',
            'An example site.',
            static fn () => [],
        );

        $txt = $generator->generate();

        $this->assertStringStartsWith("# Example\n\n> An example site.", $txt);
        $this->assertStringContainsString('- [Start](https://example.com/docs): Begin here', $txt);
    }

    public function test_llms_txt_entries_cannot_break_out_of_the_markdown_link(): void
    {
        $generator = new LlmsTxtGenerator(
            ['static' => ['Docs' => [['title' => "Bad [t]\nitle", 'url' => "https://example.com/a b/(c)\n", 'description' => "one\ntwo"]]]],
            'Example',
            null,
            static fn () => [],
        );

        $this->assertStringContainsString('- [Bad t itle](https://example.com/a%20b/%28c%29): one two', preg_replace('/\s{2,}/', ' ', $generator->generate()));
    }
}
