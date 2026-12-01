<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::connection(config('triomize.database.connection'))->create(
            config('triomize.database.table', 'triomize_analyses'),
            function (Blueprint $table) {
                $table->id();
                $table->morphs('analyzable');

                $table->string('focus_keyword')->nullable()->index();
                $table->string('page_type', 40)->default('blog_post');

                $table->unsignedTinyInteger('seo_score')->nullable();
                $table->unsignedTinyInteger('aeo_score')->nullable();
                $table->unsignedTinyInteger('geo_score')->nullable();
                $table->json('seo_checks')->nullable();
                $table->json('aeo_checks')->nullable();
                $table->json('geo_checks')->nullable();

                // Per-model inputs: supporting keywords, FAQ pairs, AEO intent questions, SEO title/description overrides ...
                $table->json('settings')->nullable();

                // Content freshness tracking (a >50 word change counts as a substantive update).
                $table->unsignedInteger('last_word_count')->nullable();
                $table->timestamp('last_substantive_update_at')->nullable();
                $table->timestamp('scored_at')->nullable();

                $table->timestamps();

                $table->unique(['analyzable_type', 'analyzable_id'], 'triomize_analyses_analyzable_unique');
            }
        );
    }

    public function down(): void
    {
        Schema::connection(config('triomize.database.connection'))->dropIfExists(
            config('triomize.database.table', 'triomize_analyses')
        );
    }
};
