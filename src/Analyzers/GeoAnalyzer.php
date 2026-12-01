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
 * GEO (Generative Engine Optimization) matrix: 11 scored checks, 100 points.
 *
 *   Authority signals (54): original_data 14, author_byline 8, author_bio 8, author_links 8,
 *                           organization_schema 8, brand_consistency 8
 *   AI accessibility  (46): ai_crawlers_allowed 16, outbound_citations 10, content_freshness 10,
 *                           date_visible 6, quotation_patterns 4
 *
 * geo_llms_txt_present is informational (0 points).
 * Gate: 2+ priority AI crawlers blocked, or a blanket "Disallow: /", caps GEO at 40.
 */
final class GeoAnalyzer implements Analyzer
{
    private const SOCIAL_DOMAINS = ['linkedin.com', 'twitter.com', 'x.com', 'github.com', 'facebook.com', 'instagram.com', 'youtube.com', 'mastodon'];

    private const SOCIAL_NOT_CREDIBLE = ['facebook.com', 'twitter.com', 'x.com', 'instagram.com', 'tiktok.com', 'pinterest.com', 'youtube.com', 'linkedin.com'];

    public function __construct(private readonly RobotsAnalyzer $robots = new RobotsAnalyzer())
    {
    }

    public function key(): string
    {
        return 'geo';
    }

    public function analyze(AnalysisContext $context, ParsedContent $content): MatrixResult
    {
        $checks = [];
        $score = 0;
        $plain = $content->plainText;

        // ── AUTHORITY SIGNALS (54) ───────────────────────────────────

        // 1. geo_original_data (14)
        $patterns = [
            // Percentages: 45%, 12.5 percent.
            '/\b\d+(\.\d+)?\s*(%|percent|per cent)/i',
            // Money / figures, either order.
            '/(?:[$£€₹]\s*\d[\d,]*(?:\.\d+)?)|(?:\b\d[\d,]*(?:\.\d+)?\s*(?:usd|inr|eur|gbp|aud|cad|dollars?|rupees?|euros?|pounds?|rs\.?))|(?:\b(?:rs\.?|usd|inr|eur|gbp)\s*\d[\d,]*(?:\.\d+)?)/iu',
            // Quantified counts: a number directly before a population or sample noun.
            '/\b\d[\d,]*\s+(respondents|users|cases|studies|participants|customers|clients|people|brands|companies|businesses|websites|organi[sz]ations|professionals|marketers|employees|visitors|subscribers|reviews|sources|patients|farmers|students)/i',
            // Research verbs: study/analysis/trial + shows/finds/reveals.
            '/\b(study|studies|research|report|survey|data|analysis|poll|census|trial|experiment|findings?)\s+(shows?|showed|finds?|found|reveals?|revealed|indicates?|indicated|suggests?|suggested|confirms?|confirmed|estimates?|reports?|reported|projects?)\b/i',
            // Citations: trigger then a capitalised proper-noun source (source match is case-sensitive).
            '/\b(?i:according to|cited by|sourced from|as reported by|per)\s+(?:the\s+|a\s+|an\s+)?[A-Z][A-Za-z.&]/',
            // Ratios / proportions: 7 out of 10, 1 in 3.
            '/\b\d[\d,]*\s+(?:out\s+of|in)\s+\d[\d,]*\b/i',
            // Multipliers / change verbs: 2x, 3 times, doubled.
            '/\b(?:\d+(?:\.\d+)?x|\d+(?:\.\d+)?\s+times|doubled|tripled|quadrupled|halved)\b/i',
        ];
        $statHits = 0;
        $statCategories = 0;
        foreach ($patterns as $pattern) {
            $count = (int) preg_match_all($pattern, $plain);
            if ($count > 0) {
                $statCategories++;
                $statHits += $count;
            }
        }
        if ($statHits >= 3 || $statCategories >= 2) {
            $points = 14;
            $passed = true;
            $msg = 'Strong data presence - multiple statistics, figures, or research citations found.';
        } elseif ($statHits >= 1) {
            $points = 7;
            $passed = 'partial';
            $msg = 'Some data found. Add another figure, percentage, or cited source for full credit.';
        } else {
            $points = 0;
            $passed = false;
            $msg = 'No statistics, percentages, or data citations found. Add original data to improve GEO citability.';
        }
        $score += $points;
        $checks['geo_original_data'] = Check::make($passed, $points, 14, $msg, 'Original statistics, percentages, and cited research are the strongest signals for AI citation. Add specific data points.');

        // 2. geo_author_byline (8)
        $authorName = $context->authorName;
        $bylineInContent = $authorName !== '' && stripos($plain, $authorName) !== false;
        if ($bylineInContent || $context->authorBoxActive) {
            $points = 8;
            $passed = true;
            $msg = $bylineInContent
                ? "Author byline \"{$authorName}\" is visible in content."
                : "Author \"{$authorName}\" is emitted in the Person schema and shown in the author box.";
        } elseif ($authorName !== '') {
            $points = 3;
            $passed = 'partial';
            $msg = "Author name \"{$authorName}\" is configured but not visible in content body. Add an author block or byline.";
        } else {
            $points = 0;
            $passed = false;
            $msg = 'No author name configured. Add an author and make the name visible on this page.';
        }
        $score += $points;
        $checks['geo_author_byline'] = Check::make($passed, $points, 8, $msg, 'Author name must appear as visible text in the page content - generative AI needs to identify who created the content');

        // 3. geo_author_bio (8)
        $bioWords = Text::wordCount($context->authorBio);
        if ($bioWords >= 50) {
            $points = 8;
            $passed = true;
            $msg = "Author biography is {$bioWords} words.";
        } elseif ($bioWords > 0) {
            $points = 4;
            $passed = 'partial';
            $msg = "Author biography has only {$bioWords} words (50+ required).";
        } else {
            $points = 0;
            $passed = false;
            $msg = 'Author biography is empty. Add a bio for the author.';
        }
        $score += $points;
        $checks['geo_author_bio'] = Check::make($passed, $points, 8, $msg, 'An author bio of 50+ words establishes expertise and credibility - a key signal for AI citation decisions');

        // 4. geo_author_links (8)
        $links = $context->authorSameAs;
        if ($context->authorUrl !== '') {
            $links[] = $context->authorUrl;
        }
        $socialLink = '';
        foreach ($links as $link) {
            foreach (self::SOCIAL_DOMAINS as $domain) {
                if (str_contains(strtolower($link), $domain)) {
                    $socialLink = $link;
                    break 2;
                }
            }
        }
        $hasProfile = $context->authorProfileUrl !== '' || $context->authorUrl !== '';
        if ($socialLink !== '') {
            $points = 8;
            $passed = true;
            $msg = "Author linked to an external identity ({$socialLink}) - emitted in the author schema.";
        } elseif ($hasProfile) {
            $points = 6;
            $passed = 'partial';
            $msg = 'Author page is set. For full GEO credit, add a LinkedIn, X, or GitHub link to the author profile.';
        } else {
            $points = 0;
            $passed = false;
            $msg = 'No external author link. Add a LinkedIn, X, or GitHub URL to the author profile.';
        }
        $score += $points;
        $checks['geo_author_links'] = Check::make($passed, $points, 8, $msg, 'Linking the author to LinkedIn, Twitter/X, or GitHub lets AI verify the author exists and has authority');

        // 5. geo_organization_schema (8)
        if ($context->hasOrganizationSchema()) {
            $points = 8;
            $passed = true;
            $msg = 'Organization schema is active.';
        } else {
            $points = 0;
            $passed = false;
            $msg = 'No Organization schema detected. Set your brand name in config/triomize.php to emit it automatically.';
        }
        $score += $points;
        $checks['geo_organization_schema'] = Check::make($passed, $points, 8, $msg, 'Organization JSON-LD tells AI tools the name, URL, and identity of the entity behind the content');

        // 6. geo_brand_consistency (8)
        $brand = trim((string) $context->brandName);
        if ($brand === '') {
            $points = 0;
            $passed = false;
            $msg = 'Set your brand name in config/triomize.php to enable this check.';
        } else {
            $mentions = (int) preg_match_all('/' . preg_quote($brand, '/') . '/i', $plain);
            if ($mentions >= 3) {
                $points = 8;
                $passed = true;
                $msg = "Brand name \"{$brand}\" used consistently ({$mentions} times).";
            } elseif ($mentions >= 1) {
                $points = 4;
                $passed = 'partial';
                $msg = "Brand name \"{$brand}\" mentioned only {$mentions} times (3+ needed).";
            } else {
                $points = 0;
                $passed = false;
                $msg = "Brand name \"{$brand}\" not found in content.";
            }
        }
        $score += $points;
        $checks['geo_brand_consistency'] = Check::make($passed, $points, 8, $msg, 'Using your brand name 3+ times reinforces entity recognition for generative AI models');

        // ── AI ACCESSIBILITY (46) ────────────────────────────────────

        // 7. geo_ai_crawlers_allowed (16)
        $robots = $this->robots->check($context->robotsTxt);
        $blockedPriority = $robots['blocked_priority'];
        $blanket = $robots['blanket_disallow'];
        if ($blanket) {
            $points = 0;
            $passed = false;
            $msg = 'Blanket "Disallow: /" in robots.txt blocks ALL crawlers including all AI agents.';
        } elseif ($blockedPriority === 0) {
            $points = 16;
            $passed = true;
            $msg = 'All priority AI crawlers are allowed in robots.txt.';
        } elseif ($blockedPriority === 1) {
            $points = 8;
            $passed = 'partial';
            $msg = '1 priority AI crawler is blocked. Check robots.txt and remove the Disallow rule.';
        } else {
            $points = 0;
            $passed = false;
            $msg = "{$blockedPriority} priority AI crawlers are blocked in robots.txt. Remove Disallow rules for AI agents.";
        }
        $score += $points;
        $checks['geo_ai_crawlers_allowed'] = Check::make($passed, $points, 16, $msg, 'GPTBot, ClaudeBot, PerplexityBot, and Google-Extended must not be blocked in robots.txt - blocking prevents AI citation');

        // 8. geo_outbound_citations (10)
        $credible = 0;
        foreach ($content->externalLinks as $host) {
            $social = false;
            foreach (self::SOCIAL_NOT_CREDIBLE as $domain) {
                if ($host === $domain || str_ends_with($host, '.' . $domain)) {
                    $social = true;
                    break;
                }
            }
            if (! $social) {
                $credible++;
            }
        }
        if ($credible >= 2) {
            $points = 10;
            $passed = true;
            $msg = "Found {$credible} credible outbound citations.";
        } elseif ($credible === 1) {
            $points = 5;
            $passed = 'partial';
            $msg = 'Only 1 credible outbound citation (2+ needed).';
        } else {
            $points = 0;
            $passed = false;
            $msg = 'No credible outbound citations. Link to 2+ authoritative external sources.';
        }
        $score += $points;
        $checks['geo_outbound_citations'] = Check::make($passed, $points, 10, $msg, 'Citing 2+ credible external sources signals evidence-based content, increasing AI citation probability');

        // 9. geo_content_freshness (10)
        $updated = $context->freshnessTimestamp();
        $now = $context->currentTime();
        $days = (int) floor(($now - $updated) / 86400);
        $ago = Text::humanTimeDiff($updated, $now);
        if ($days <= 365) {
            $points = 10;
            $passed = true;
            $msg = "Content is fresh (updated {$ago} ago).";
        } elseif ($days <= 730) {
            $points = 5;
            $passed = 'partial';
            $msg = "Content is moderately fresh (updated {$ago} ago). Update within 12 months for full credit.";
        } else {
            $points = 0;
            $passed = false;
            $msg = "Content is outdated (updated {$ago} ago). Update to maintain GEO citability.";
        }
        $score += $points;
        $checks['geo_content_freshness'] = Check::make($passed, $points, 10, $msg, 'Content updated within 12 months signals active maintenance - generative AI models prefer citing recent, maintained content');

        // 10. geo_date_visible (6)
        $html = $content->html;
        $hasDate = $context->publishedAt !== null;
        $dateInContent = false;
        if ($hasDate) {
            $published = $context->publishedAt;
            $dateInContent = stripos($plain, $published->format('F j, Y')) !== false
                || stripos($plain, $published->format('Y-m-d')) !== false;
        }
        $dateInContent = $dateInContent
            || stripos($html, '<time') !== false
            || stripos($html, 'datePublished') !== false
            || stripos($html, 'dateModified') !== false;

        if ($hasDate && ($context->articleSchema || $dateInContent)) {
            $points = 6;
            $passed = true;
            $msg = $context->articleSchema
                ? 'Publication date is exposed to AI engines via the Article schema (datePublished and dateModified).'
                : 'Publication date is visible in the page content.';
        } elseif ($hasDate) {
            $points = 3;
            $passed = 'partial';
            $msg = 'This content has a publish date but no Article schema or visible date. Add a visible date in the content.';
        } else {
            $points = 0;
            $passed = false;
            $msg = 'No publication date found for this content.';
        }
        $score += $points;
        $checks['geo_date_visible'] = Check::make($passed, $points, 6, $msg, 'A visible publication date lets AI tools assess content freshness and relevance for citation');

        // 11. geo_quotation_patterns (4)
        $attribution = [
            '/\b(according to|as per|as reported by|as noted by|as stated by|as cited by|as shown by|citing|quoted in|sourced from)\b/i',
            '/\bper\s+(?:a|an|the)?\s*(?:report|study|survey|research|analysis|data|poll|paper)\b/i',
            '/\b(?:study|studies|report|survey|research|analysis|poll|paper|whitepaper|dataset|census)\b[^.?!]{0,40}\b(?:by|from|conducted|published|released|shows?|showed|found|finds?|reveals?|revealed|indicates?|indicated|suggests?|suggested|concluded|estimates?|estimated)\b/i',
            '/\b[A-Z][A-Za-z0-9&.\-]+(?:\s+[A-Z][A-Za-z0-9&.\-]+){0,4}\s+(?:says?|said|reports?|reported|states?|stated|notes?|noted|finds?|found|reveals?|revealed|confirms?|confirmed|estimates?|estimated|announced|published|suggests?|suggested|claims?|claimed|observed|concluded|predicts?|predicted|explains?|explained|argues?|argued|writes?|wrote)\b/',
            '/\b[A-Z][A-Za-z0-9&.\-]{1,40}(?:\x{2019}|\')s\s+(?:data|research|study|report|analysis|survey|findings|figures|estimate|forecast)\b/u',
            '/\b(?:say|says|said|states|stated|noted?|wrote|writes|according to)\b[^.?!]{0,60}["\x{201c}]/iu',
            '/["\x{201c}][^"\x{201d}]{25,240}["\x{201d}]/u',
        ];
        $citations = 0;
        foreach (preg_split('/(?<=[.?!])\s+/u', $plain) ?: [] as $sentence) {
            $sentence = trim($sentence);
            if ($sentence === '') {
                continue;
            }
            foreach ($attribution as $pattern) {
                if (preg_match($pattern, $sentence)) {
                    $citations++;
                    break;
                }
            }
        }
        if ($citations >= 2) {
            $points = 4;
            $passed = true;
            $msg = number_format($citations) . ' expert citations or attributed statements found.';
        } elseif ($citations === 1) {
            $points = 2;
            $passed = 'partial';
            $msg = 'One citation found. Add at least one more - e.g. "According to ...", a study or report, or an attributed quote.';
        } else {
            $points = 0;
            $passed = false;
            $msg = 'No expert citations or attributed statements found. Cite sources with "According to ...", reference a study or report, or add attributed quotes.';
        }
        $score += $points;
        $checks['geo_quotation_patterns'] = Check::make($passed, $points, 4, $msg, 'Expert citations and attributed quotes signal well-researched content that AI is more likely to cite');

        // Informational (unscored): llms.txt
        $llms = $context->llmsTxtActive;
        $checks['geo_llms_txt_present'] = Check::info(
            $llms === true,
            $llms === true
                ? 'llms.txt is active (informational - not scored).'
                : 'llms.txt not active (informational - not scored).',
            'llms.txt adoption is negligible and Google has stated it ignores it. Kept as informational only.'
        );

        // ── Gate ─────────────────────────────────────────────────────
        $final = min(100, $score);
        $gated = false;
        if (($blockedPriority >= 2 || $blanket) && $final > 40) {
            $final = 40;
            $gated = true;
        }

        return new MatrixResult('geo', $final, $checks, $gated);
    }
}
