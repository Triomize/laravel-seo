<?php

declare(strict_types=1);

namespace Triomize\LaravelSeo\Tests\Feature;

use Triomize\LaravelSeo\Models\Analysis;
use Triomize\LaravelSeo\Support\Report;
use Triomize\LaravelSeo\Tests\TestCase;

class HasTriomizeTest extends TestCase
{
    public function test_analyze_seo_stores_scores_on_the_polymorphic_relation(): void
    {
        $post = $this->makePost();
        $post->setTriomize(['focus_keyword' => 'generative engine optimization']);

        $report = $post->analyzeSeo();

        $this->assertInstanceOf(Report::class, $report);
        $this->assertSame($report->seo->score, $post->triomizeScore('seo'));
        $this->assertSame($report->geo->score, $post->triomizeScore('geo'));
        $this->assertDatabaseHas('triomize_analyses', [
            'analyzable_type' => $post->getMorphClass(),
            'analyzable_id' => $post->getKey(),
        ]);
        $this->assertNotEmpty($post->triomizeChecks('seo'));
    }

    public function test_re_analysis_updates_the_same_row(): void
    {
        $post = $this->makePost();
        $post->analyzeSeo();
        $post->analyzeSeo();

        $this->assertSame(1, Analysis::count());
    }

    public function test_persist_false_does_not_write(): void
    {
        $this->makePost()->analyzeSeo(persist: false);

        $this->assertSame(0, Analysis::count());
    }

    public function test_deleting_the_model_removes_its_analysis(): void
    {
        $post = $this->makePost();
        $post->analyzeSeo();
        $post->delete();

        $this->assertSame(0, Analysis::count());
    }

    public function test_duplicate_focus_keyword_is_detected_across_models(): void
    {
        $a = $this->makePost();
        $a->setTriomize(['focus_keyword' => 'geo']);
        $b = $this->makePost(['slug' => 'other']);
        $b->setTriomize(['focus_keyword' => 'geo']);

        $this->assertTrue($b->triomizeContext()->keywordUsedElsewhere);
    }

    public function test_score_scope(): void
    {
        $post = $this->makePost();
        $post->analyzeSeo();

        $this->assertSame(1, $post::query()->triomizeScoreAtLeast(0)->count());
        $this->assertSame(0, $post::query()->triomizeScoreAtLeast(101)->count());
    }

    public function test_schema_helper_returns_json_ld(): void
    {
        $this->assertStringContainsString('application/ld+json', $this->makePost()->triomizeSchema());
    }
}
