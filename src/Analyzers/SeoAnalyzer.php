<?php

declare(strict_types=1);

namespace Triomize\LaravelSeo\Analyzers;

use Triomize\LaravelSeo\Contracts\Analyzer;
use Triomize\LaravelSeo\Support\AnalysisContext;
use Triomize\LaravelSeo\Support\Check;
use Triomize\LaravelSeo\Support\MatrixResult;
use Triomize\LaravelSeo\Support\ParsedContent;
use Triomize\LaravelSeo\Support\Text;

/**
 * SEO scoring matrix: 22 scored checks, 100 points.
 *
 *   SEO meta data  (30): title_keyword 12, keyword_in_url 4, keyword_unique 3, meta_keyword 3, meta_length 3, image_alt 5
 *   Content SEO    (35): keyword_first_100 8, h1_unique 4, headings_structure 6, keyword_in_subheading 4,
 *                        content_depth 6, readability 4, image_present 2, toc 1
 *   Linking        (12): internal_links 8, outbound_links 4
 *   Technical SEO  (23): robots_index 6, canonical 4, https 3, viewport 2, sitemap 2, schema_present 6
 *
 * Plus unscored extras: keyword-density info row, a keyword-stuffing penalty (up to -6)
 * and an optional supporting-keywords check (up to +6, capped at 100 overall).
 */
final class SeoAnalyzer implements Analyzer
{
    private const PAGE_TYPE_DEPTH = [
        'blog_post' => 600, 'faq_page' => 600, 'homepage' => 600, 'about_page' => 600, 'landing_page' => 600,
        'service_page' => 800, 'news_press' => 800, 'product_page' => 1000, 'how_to_guide' => 1000,
    ];

    public function key(): string
    {
        return 'seo';
    }

    public function analyze(AnalysisContext $context, ParsedContent $content): MatrixResult
    {
        $checks = [];
        $score = 0;

        $kw = strtolower(trim($context->focusKeyword));
        $title = strtolower($context->title);
        $plain = $content->plainText;
        $html = $content->html;
        $wordCount = $content->wordCount;
        $headings = $content->headings;
        $metaDesc = trim($context->metaDescription);

        // ── SEO META DATA (30) ───────────────────────────────────────

        // 1. seo_title_keyword (12)
        $tip = 'Include your focus keyword in the first 60 characters of the title';
        if ($kw === '') {
            $checks['seo_title_keyword'] = Check::make(false, 0, 12, 'Set a focus keyword to enable this check.', $tip);
        } else {
            $pos = strpos($title, $kw);
            if ($pos === false) {
                $checks['seo_title_keyword'] = Check::make(false, 0, 12, 'Focus keyword not found in SEO title.', $tip);
            } elseif ($pos < 60) {
                $checks['seo_title_keyword'] = Check::make(true, 12, 12, 'Keyword found in title before character 60.', $tip);
            } else {
                $checks['seo_title_keyword'] = Check::make('partial', 6, 12, 'Keyword found in title but after character 60 - move it earlier.', $tip);
            }
        }
        $score += $checks['seo_title_keyword']['points'];

        // 2. seo_keyword_in_url (4)
        $tip = 'Your URL slug should contain the focus keyword with hyphens';
        $slugKeyword = Text::slug($kw);
        if ($kw !== '' && $slugKeyword !== '' && str_contains(strtolower($context->slug), $slugKeyword)) {
            $checks['seo_keyword_in_url'] = Check::make(true, 4, 4, 'Focus keyword found in URL slug.', $tip);
        } else {
            $checks['seo_keyword_in_url'] = Check::make(false, 0, 4, 'Focus keyword not found in URL slug.', $tip);
        }
        $score += $checks['seo_keyword_in_url']['points'];

        // 3. seo_keyword_unique (3)
        $tip = 'Using the same keyword on multiple pages causes keyword cannibalization';
        if ($kw !== '' && $context->keywordUsedElsewhere) {
            $checks['seo_keyword_unique'] = Check::make(false, 0, 3, 'This keyword is used on another page - keyword cannibalization risk.', $tip);
        } elseif ($kw !== '') {
            $checks['seo_keyword_unique'] = Check::make(true, 3, 3, 'Focus keyword is unique to this page.', $tip);
        } else {
            $checks['seo_keyword_unique'] = Check::make(true, 3, 3, 'No duplicate keyword usage detected.', $tip);
        }
        $score += $checks['seo_keyword_unique']['points'];

        // 4. seo_meta_keyword (3)
        $tip = 'A keyword-relevant meta description improves click-through rate from search results';
        if ($metaDesc === '') {
            $checks['seo_meta_keyword'] = Check::make(false, 0, 3, 'No meta description set.', $tip);
        } elseif ($kw !== '' && stripos($metaDesc, $kw) !== false) {
            $checks['seo_meta_keyword'] = Check::make(true, 3, 3, 'Focus keyword present in meta description.', $tip);
        } else {
            $checks['seo_meta_keyword'] = Check::make('partial', 1, 3, 'Meta description set but does not contain the focus keyword.', $tip);
        }
        $score += $checks['seo_meta_keyword']['points'];

        // 5. seo_meta_length (3)
        $tip = 'Meta description should be 120-160 characters for optimal display in search results';
        $descLen = mb_strlen($metaDesc);
        if ($descLen >= 120 && $descLen <= 160) {
            $checks['seo_meta_length'] = Check::make(true, 3, 3, "Meta description length is ideal ({$descLen} characters).", $tip);
        } elseif ($descLen > 0) {
            $checks['seo_meta_length'] = Check::make('partial', 2, 3, "Meta description length is {$descLen} characters (ideal: 120-160).", $tip);
        } else {
            $checks['seo_meta_length'] = Check::make(false, 0, 3, 'No meta description set.', $tip);
        }
        $score += $checks['seo_meta_length']['points'];

        // 6. seo_image_alt (5) - alt coverage across body images and the featured image.
        $tip = 'All images should have descriptive alt text for accessibility and image search';
        $imgTotal = count($content->images);
        $imgWithAlt = count(array_filter($content->images, static fn (array $i): bool => trim($i['alt']) !== ''));
        if ($imgTotal === 0) {
            $checks['seo_image_alt'] = Check::make(false, 0, 5, 'No images found - add images with descriptive alt text.', $tip);
        } elseif ($imgWithAlt === $imgTotal) {
            $checks['seo_image_alt'] = Check::make(true, 5, 5, "All {$imgTotal} image(s) have alt text.", $tip);
        } elseif ($imgWithAlt > 0) {
            $missing = $imgTotal - $imgWithAlt;
            $checks['seo_image_alt'] = Check::make('partial', 3, 5, "{$imgWithAlt} of {$imgTotal} images have alt text. Add alt text to the remaining {$missing}.", $tip);
        } else {
            $checks['seo_image_alt'] = Check::make(false, 0, 5, "None of the {$imgTotal} images have alt text.", $tip);
        }
        $score += $checks['seo_image_alt']['points'];

        // ── CONTENT SEO (35) ─────────────────────────────────────────

        // 7. seo_keyword_first_100 (8)
        $tip = 'Place your focus keyword within the opening paragraph';
        $first100 = strtolower(implode(' ', array_slice($content->words, 0, 100)));
        $first150 = strtolower(implode(' ', array_slice($content->words, 0, 150)));
        if ($kw !== '' && str_contains($first100, $kw)) {
            $checks['seo_keyword_first_100'] = Check::make(true, 8, 8, 'Keyword found in first 100 words.', $tip);
        } elseif ($kw !== '' && str_contains($first150, $kw)) {
            $checks['seo_keyword_first_100'] = Check::make('partial', 4, 8, 'Keyword found in words 101-150. Move it earlier.', $tip);
        } else {
            $checks['seo_keyword_first_100'] = Check::make(false, 0, 8, 'Focus keyword not found in the first 150 words.', $tip);
        }
        $score += $checks['seo_keyword_first_100']['points'];

        // 8. seo_h1_unique (4)
        $h1Count = preg_match_all('/<h1\b[^>]*>/i', $html);
        if ($h1Count === 0) {
            $checks['seo_h1_unique'] = Check::make(true, 4, 4, 'No H1 in the content body - the page title is used as the H1.', 'Your layout should render the page title as the single H1 - do not add H1 tags inside content');
        } elseif ($h1Count === 1) {
            $checks['seo_h1_unique'] = Check::make(true, 4, 4, 'Exactly one H1 tag found in content.', 'Page should have exactly one H1 tag - no more, no less');
        } else {
            $checks['seo_h1_unique'] = Check::make(false, 0, 4, "Multiple H1 tags ({$h1Count}) in content body. The page title is already the H1 - remove H1 tags from content.", 'Page should have exactly one H1. Do not add extra H1 tags inside content.');
        }
        $score += $checks['seo_h1_unique']['points'];

        // 9. seo_headings_structure (6)
        $tip = 'Use at least 2 H2 subheadings to structure your content logically';
        $h2 = count(array_filter($headings, static fn (array $h): bool => $h['level'] === 2));
        $h3 = count(array_filter($headings, static fn (array $h): bool => $h['level'] === 3));
        if ($h2 >= 2) {
            $checks['seo_headings_structure'] = Check::make(true, 6, 6, "Good heading structure ({$h2} H2s and {$h3} H3s).", $tip);
        } elseif ($h2 === 1) {
            $checks['seo_headings_structure'] = Check::make('partial', 3, 6, 'Only 1 H2 found. Add at least one more H2 to improve structure.', $tip);
        } else {
            $checks['seo_headings_structure'] = Check::make(false, 0, 6, 'No H2 subheadings found. Add at least 2 H2 headings to structure content.', $tip);
        }
        $score += $checks['seo_headings_structure']['points'];

        // 10. seo_keyword_in_subheading (4)
        $tip = 'Include your focus keyword in at least one H2 or H3 heading';
        $headingText = implode(' ', array_column($headings, 'text'));
        if ($kw !== '' && stripos($headingText, $kw) !== false) {
            $checks['seo_keyword_in_subheading'] = Check::make(true, 4, 4, 'Focus keyword found in a subheading.', $tip);
        } else {
            $checks['seo_keyword_in_subheading'] = Check::make(false, 0, 4, 'Focus keyword not found in any H2 or H3 heading.', $tip);
        }
        $score += $checks['seo_keyword_in_subheading']['points'];

        // 11. seo_content_depth (6)
        $softMin = self::PAGE_TYPE_DEPTH[$context->pageType] ?? 600;
        if ($wordCount < 300) {
            $checks['seo_content_depth'] = Check::make(false, 0, 6, "Content is too thin ({$wordCount} words). Aim for at least 300 words as an absolute minimum.", 'Content must have sufficient depth - aim for the soft minimum for your page type');
        } elseif ($wordCount < $softMin) {
            $checks['seo_content_depth'] = Check::make('partial', 3, 6, "Content is {$wordCount} words - below the {$softMin}-word soft minimum for this page type.", 'Depth matters more than word count - add subheadings and cover the topic thoroughly');
        } elseif ($h2 >= 2) {
            $checks['seo_content_depth'] = Check::make(true, 6, 6, "Content is {$wordCount} words with good heading structure - meets depth threshold.", 'Great - sufficient depth and structure for this page type');
        } else {
            $checks['seo_content_depth'] = Check::make('partial', 4, 6, "Content length is good ({$wordCount} words) but lacks subheading structure. Add H2 headings.", 'Content length is fine but add H2 subheadings to improve content depth signals');
        }
        $score += $checks['seo_content_depth']['points'];

        // 12. seo_readability (4) - paragraph length + mean sentence length.
        $tip = 'Keep paragraphs under 150 words and mean sentence length under 20 words';
        $paragraphs = [];
        if (preg_match_all('/<p\b[^>]*>(.*?)<\/p>/is', $html, $pm)) {
            $paragraphs = array_filter(array_map(static fn (string $p): string => trim(Text::stripTags($p)), $pm[1]));
        }
        if ($paragraphs === []) {
            $paragraphs = array_filter(array_map('trim', explode("\n\n", $plain)));
        }
        $longParas = 0;
        $longSnips = [];
        foreach ($paragraphs as $para) {
            if (Text::wordCount($para) > 150) {
                $longParas++;
                $longSnips[] = implode(' ', array_slice(Text::words($para), 0, 8));
            }
        }
        $avg = round($content->avgSentenceLength, 1);
        $paraOk = $longParas === 0;
        $sentOk = $avg > 0 && $avg <= 20;
        $sentWarn = $avg > 20 && $avg <= 25;
        if ($paraOk && $sentOk) {
            $checks['seo_readability'] = Check::make(true, 4, 4, "Readability is good - short paragraphs and average sentence length {$avg} words.", $tip);
        } elseif ($paraOk && $sentWarn) {
            $checks['seo_readability'] = Check::make('partial', 2, 4, "Paragraphs are fine but mean sentence length is {$avg} words (aim for under 20).", $tip);
        } elseif (! $paraOk && $sentOk) {
            $checks['seo_readability'] = Check::make('partial', 2, 4, "{$longParas} paragraph(s) exceed 150 words. Consider splitting.", $tip) + ['long_para_snips' => $longSnips];
        } else {
            $msg = ! $paraOk
                ? "{$longParas} paragraph(s) exceed 150 words and sentence length is {$avg} words (aim: both under limits)."
                : "Mean sentence length is {$avg} words. Keep under 20 words for readability.";
            $checks['seo_readability'] = Check::make(false, 0, 4, $msg, $tip) + ($paraOk ? [] : ['long_para_snips' => $longSnips]);
        }
        $score += $checks['seo_readability']['points'];

        // 13. seo_image_present (2)
        $hasImage = $content->images !== [];
        $checks['seo_image_present'] = Check::make(
            $hasImage,
            $hasImage ? 2 : 0,
            2,
            $hasImage ? 'Image found in content.' : 'No images found. Add at least one image.',
            'Include at least one image to improve engagement and image search visibility'
        );
        $score += $checks['seo_image_present']['points'];

        // 14. seo_toc (1)
        $hasToc = str_contains($html, 'table-of-contents')
            || str_contains($html, 'ez-toc')
            || str_contains($html, 'wp-block-table-of-contents')
            || substr_count($html, '<ol') >= 1
            || substr_count($html, '<ul') >= 2;
        $checks['seo_toc'] = Check::make(
            $hasToc,
            $hasToc ? 1 : 0,
            1,
            $hasToc ? 'Table of contents or structured list detected.' : 'No table of contents or structured list found.',
            'A table of contents signals well-structured long-form content to search engines'
        );
        $score += $checks['seo_toc']['points'];

        // ── LINKING (12) ─────────────────────────────────────────────

        // 15. seo_internal_links (8)
        $tip = 'Link to at least 2 other relevant pages on your website';
        $internal = $content->internalLinks;
        if ($internal >= 2) {
            $checks['seo_internal_links'] = Check::make(true, 8, 8, "Found {$internal} internal links.", $tip);
        } elseif ($internal === 1) {
            $checks['seo_internal_links'] = Check::make('partial', 4, 8, 'Only 1 internal link found. Add at least one more.', $tip);
        } else {
            $checks['seo_internal_links'] = Check::make(false, 0, 8, 'No internal links found in content.', $tip);
        }
        $score += $checks['seo_internal_links']['points'];

        // 16. seo_outbound_links (4)
        $tip = 'Link to at least one credible external source without nofollow';
        $dofollow = 0;
        $anyExternal = 0;
        $siteHost = $context->siteHost();
        foreach ($content->links as $link) {
            if ($link['host'] === null || $link['host'] === $siteHost) {
                continue;
            }
            $anyExternal++;
            if (! str_contains($link['rel'], 'nofollow')) {
                $dofollow++;
            }
        }
        if ($dofollow >= 1) {
            $checks['seo_outbound_links'] = Check::make(true, 4, 4, 'Outbound dofollow link to external resource found.', $tip);
        } elseif ($anyExternal >= 1) {
            $checks['seo_outbound_links'] = Check::make('partial', 2, 4, 'External links found but all have nofollow. Add a dofollow outbound link.', $tip);
        } else {
            $checks['seo_outbound_links'] = Check::make(false, 0, 4, 'No outbound links found. Add at least one external resource link.', $tip);
        }
        $score += $checks['seo_outbound_links']['points'];

        // ── TECHNICAL SEO (23) ───────────────────────────────────────

        // 17. seo_robots_index (6)
        $noindex = $context->noindex;
        $checks['seo_robots_index'] = Check::make(
            ! $noindex,
            $noindex ? 0 : 6,
            6,
            $noindex ? 'Page is set to noindex - search engines will not index this page.' : 'Page is set to index.',
            'Page must not have a noindex tag or search engines will ignore it'
        );
        $score += $checks['seo_robots_index']['points'];

        // 18. seo_canonical (4)
        $canonical = trim((string) $context->canonical);
        $canonicalOk = $canonical === '' || rtrim($canonical, '/') === rtrim($context->url, '/');
        $checks['seo_canonical'] = Check::make(
            $canonicalOk ? true : 'partial',
            $canonicalOk ? 4 : 2,
            4,
            $canonicalOk ? 'Self-referencing canonical tag active.' : 'Canonical URL does not match the page URL. Check that it is intentional.',
            'Every page needs a self-referencing canonical to prevent duplicate content'
        );
        $score += $checks['seo_canonical']['points'];

        // 19. seo_https (3)
        $isHttps = str_starts_with(strtolower($context->url), 'https://');
        $checks['seo_https'] = Check::make(
            $isHttps,
            $isHttps ? 3 : 0,
            3,
            $isHttps ? 'HTTPS is active.' : 'Page is not served over HTTPS. Enable SSL.',
            'Site must be served over HTTPS - Google uses this as a ranking signal'
        );
        $score += $checks['seo_https']['points'];

        // 20. seo_viewport (2)
        $tip = 'Viewport meta tag required for correct mobile rendering';
        if ($context->hasViewport === true) {
            $checks['seo_viewport'] = Check::make(true, 2, 2, 'Viewport meta tag present.', $tip);
        } elseif ($context->hasViewport === false) {
            $checks['seo_viewport'] = Check::make(false, 0, 2, 'Viewport meta tag is missing. Add <meta name="viewport" content="width=device-width, initial-scale=1">.', $tip);
        } else {
            $checks['seo_viewport'] = Check::make('partial', 1, 2, 'Cannot confirm the viewport meta tag from content alone - verify your layout includes it.', $tip);
        }
        $score += $checks['seo_viewport']['points'];

        // 21. seo_sitemap (2)
        $tip = 'Publish an XML sitemap (for example /sitemap.xml) and reference it in robots.txt';
        if ($context->sitemapAvailable === true) {
            $checks['seo_sitemap'] = Check::make(true, 2, 2, 'XML sitemap is detectable.', $tip);
        } elseif ($context->sitemapAvailable === false) {
            $checks['seo_sitemap'] = Check::make(false, 0, 2, 'XML sitemap not detected. Publish one and reference it in robots.txt.', $tip);
        } else {
            $checks['seo_sitemap'] = Check::make('partial', 1, 2, 'Sitemap status unknown. Set triomize.site.sitemap or analyze a live URL to confirm.', $tip);
        }
        $score += $checks['seo_sitemap']['points'];

        // 22. seo_schema_present (6)
        $article = $context->articleSchema;
        $org = $context->hasOrganizationSchema();
        if ($article && $org) {
            $checks['seo_schema_present'] = Check::make(true, 6, 6, 'Article and Organization JSON-LD are present for this page.', 'Article and Organization JSON-LD schema improve search appearance and AI understanding');
        } elseif ($article) {
            $checks['seo_schema_present'] = Check::make('partial', 3, 6, 'Article schema is present. Set a brand name in config/triomize.php to add Organization schema too.', 'Set your brand name to enable Organization schema');
        } elseif ($org) {
            $checks['seo_schema_present'] = Check::make('partial', 3, 6, 'Organization schema is present. Article schema is not emitted for this content.', 'Article and Organization JSON-LD schema improve search appearance and AI understanding');
        } else {
            $checks['seo_schema_present'] = Check::make(false, 0, 6, 'No schema is present for this content. Set a brand name and enable Article schema.', 'Schema markup helps search engines and AI understand your content structure');
        }
        $score += $checks['seo_schema_present']['points'];

        $final = min(100, $score);

        // ── Keyword density: informational row + anti-stuffing penalty ──
        if ($kw !== '' && $wordCount > 0) {
            $kwCount = substr_count(strtolower($plain), $kw);
            $density = round(($kwCount / $wordCount) * 100, 1);
            $idealMin = max(1, (int) round($wordCount * 0.01));
            $idealMax = max(1, (int) round($wordCount * 0.02));

            if ($density >= 1.0 && $density <= 3.5) {
                $checks['seo_keyword_density_info'] = Check::info(true, "Keyword density: {$density}% ({$kwCount} uses) - healthy range. Ideal: {$idealMin}-{$idealMax} uses for {$wordCount} words.", 'Keyword density is shown for reference only. Ideal range is 1-2% of total word count. Penalty fires above 3.5%.');
            } elseif ($density > 0 && $density < 1.0) {
                $checks['seo_keyword_density_info'] = Check::info('partial', "Keyword density: {$density}% ({$kwCount} uses) - slightly low. Ideal: {$idealMin}-{$idealMax} uses for {$wordCount} words.", 'Keyword density is shown for reference only. Ideal range is 1-2% of total word count. Penalty fires above 3.5%.');
            } else {
                $checks['seo_keyword_density_info'] = Check::info(false, "Keyword density: {$density}% ({$kwCount} uses) - " . ($density > 3.5 ? 'too high' : 'keyword not found') . ". Ideal: {$idealMin}-{$idealMax} uses for {$wordCount} words.", 'Keyword density is shown for reference only. Ideal range is 1-2% of total word count. Penalty fires above 3.5%.');
            }

            if ($density > 3.5) {
                $penalty = min(6, (int) round(($density - 3.5) * 2));
                $final = max(0, $final - $penalty);
                $checks['seo_keyword_density_penalty'] = Check::penalty($penalty, "Keyword stuffing penalty: -{$penalty} pts. Density is {$density}% ({$kwCount} uses) - reduce to {$idealMin}-{$idealMax} uses.", 'Density above 3.5% triggers a score deduction of up to 6 pts. Write naturally and avoid forced repetition.');
            }
        } elseif ($kw !== '') {
            $checks['seo_keyword_density_info'] = Check::info(false, 'Keyword density: keyword not found in content.', 'Keyword density is shown for reference only. Ideal range is 1-2% of total word count.');
        }

        // ── Supporting keywords (optional add-on, up to +6) ──
        $supporting = array_values(array_filter(array_map('trim', $context->supportingKeywords)));
        if ($supporting !== []) {
            $found = 0;
            $missing = [];
            foreach ($supporting as $sk) {
                if (stripos($plain, $sk) !== false) {
                    $found++;
                } else {
                    $missing[] = $sk;
                }
            }
            $total = count($supporting);
            $points = (int) round(($found / $total) * 6);
            $passed = $found === $total ? true : ($found > 0 ? 'partial' : false);
            $msg = match (true) {
                $found === $total => "All {$total} supporting keyword(s) found in content.",
                $found > 0 => "{$found} of {$total} supporting keywords found. Missing: " . implode(', ', $missing) . '.',
                default => 'No supporting keywords found in content. Add: ' . implode(', ', $missing) . '.',
            };
            $checks['seo_supporting_keywords'] = Check::make($passed, $points, 6, $msg, 'Supporting keywords should each appear at least once to build topical depth');
            $final = min(100, $final + $points);
        }

        return new MatrixResult('seo', $final, $checks);
    }
}
