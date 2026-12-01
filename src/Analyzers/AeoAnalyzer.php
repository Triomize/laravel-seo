<?php

declare(strict_types=1);

namespace Triomize\LaravelSeo\Analyzers;

use Triomize\LaravelSeo\Contracts\Analyzer;
use Triomize\LaravelSeo\Support\AnalysisContext;
use Triomize\LaravelSeo\Support\Check;
use Triomize\LaravelSeo\Support\FaqExtractor;
use Triomize\LaravelSeo\Support\MatrixResult;
use Triomize\LaravelSeo\Support\ParsedContent;
use Triomize\LaravelSeo\Support\Text;

/**
 * AEO (Answer Engine Optimization) matrix: 11 scored checks + an optional intent check, 100 points.
 *
 *   Answer structure (54): answer_first 16, h1_format 12, headings_question 12, faq_present 8, faq_schema_valid 6
 *   Content format   (46): extractable_block 10, definition_block 8, sentence_length 8, freshness 8,
 *                          schema_present 6, author_trust 6
 *   Optional intent  (+10): aeo_intent_set, only counted when intent questions are declared
 *
 * Gate: a noindex page is capped at 40.
 */
final class AeoAnalyzer implements Analyzer
{
    private const INTERROGATIVES = [
        'what', 'how', 'why', 'when', 'where', 'which', 'who', 'whom', 'whose',
        'does', 'do', 'did', 'is', 'are', 'was', 'were', 'can', 'could', 'should', 'would', 'will', 'may',
    ];

    public function key(): string
    {
        return 'aeo';
    }

    public function analyze(AnalysisContext $context, ParsedContent $content): MatrixResult
    {
        $checks = [];
        $score = 0;
        $html = $content->html;
        $title = $context->heading();
        $words = $content->words;

        // ── ANSWER STRUCTURE (54) ────────────────────────────────────

        // 1. aeo_answer_first (16)
        $chunk100 = implode(' ', array_slice($words, 0, 100));
        $chunk150 = implode(' ', array_slice($words, 0, 150));
        $defPattern = '/\b[\w][\w\s]{1,40}\b\s+(is|are|was|were|means|refers to|defined as|describes|represents)\b/i';
        $directPattern = '/^(yes|no|the answer is|in short|simply put|to put it simply|briefly)/i';

        $sentences = preg_split('/(?<=[.?!])\s+/', $chunk100) ?: [];
        $firstSentenceWords = isset($sentences[0]) ? Text::wordCount($sentences[0]) : 999;
        $firstShort = $firstSentenceWords >= 5 && $firstSentenceWords <= 20;

        $points = 0;
        $passed = false;
        $msg = 'No direct answer sentence found in the opening 100 words. Start with a clear declarative statement.';

        if (preg_match($defPattern, $chunk100) || preg_match($directPattern, ltrim($chunk100))) {
            $points = 16;
            $passed = true;
            $msg = 'Direct answer or definition sentence found in the first 100 words.';
        } elseif ($firstShort) {
            $points = 10;
            $passed = 'partial';
            $msg = 'Opening sentence is concise but lacks a clear definition or direct answer. Add a sentence like "X is..." or "X means..." to the opener.';
        } elseif (preg_match($defPattern, $chunk150)) {
            $points = 8;
            $passed = 'partial';
            $msg = 'Direct answer found in words 101-150. Move it into the first 100 words.';
        }
        $score += $points;
        $checks['aeo_answer_first'] = Check::make($passed, $points, 16, $msg, 'Open with a direct answer sentence (e.g. "X is...") - AI engines extract this as the featured snippet. Keyword placement is already scored in SEO.');

        // 2. aeo_h1_format (12)
        $firstWord = strtolower((string) preg_replace('/[^a-z]/i', '', explode(' ', $title)[0] ?? ''));
        $endsWithQuestion = str_ends_with($title, '?');
        $titleWords = Text::wordCount($title);
        if ($endsWithQuestion || in_array($firstWord, self::INTERROGATIVES, true)) {
            $points = 12;
            $passed = true;
            $msg = 'H1 is correctly formatted as a question.';
        } elseif ($titleWords <= 8) {
            $points = 6;
            $passed = 'partial';
            $msg = 'H1 is a concise topic statement. Reformatting as a question (e.g. adding "How to..." or "What is...") would improve AEO score.';
        } else {
            $points = 0;
            $passed = false;
            $msg = 'H1 is not formatted as a question or concise topic statement. Rewrite as a question starting with What/How/Why/When.';
        }
        $score += $points;
        $checks['aeo_h1_format'] = Check::make($passed, $points, 12, $msg, 'H1 should be phrased as a question or direct topic statement to signal answer intent to AI engines');

        // 3. aeo_headings_question (12)
        $subheadings = array_filter($content->headings, static fn (array $h): bool => in_array($h['level'], [2, 3], true));
        $totalHeadings = count($subheadings);
        $questionHeadings = 0;
        foreach ($subheadings as $h) {
            $fw = strtolower((string) preg_replace('/[^a-z]/i', '', explode(' ', $h['text'])[0] ?? ''));
            if (str_ends_with($h['text'], '?') || in_array($fw, self::INTERROGATIVES, true)) {
                $questionHeadings++;
            }
        }
        if ($totalHeadings === 0) {
            $points = 0;
            $passed = false;
            $msg = 'No H2 or H3 headings found.';
        } else {
            $ratio = $questionHeadings / $totalHeadings;
            $pct = (int) round($ratio * 100);
            if ($ratio >= 0.5) {
                $points = 12;
                $passed = true;
                $msg = "Half or more of your H2/H3 headings are questions ({$pct}%).";
            } elseif ($ratio >= 0.25) {
                $points = 6;
                $passed = 'partial';
                $msg = "{$pct}% of your H2/H3 headings are questions. Aim for 50%+ for full credit.";
            } else {
                $points = 0;
                $passed = false;
                $msg = "Only {$pct}% of H2/H3 headings are questions. Add a few question-style headings (What/How/Why...) to improve AEO.";
            }
        }
        $score += $points;
        $checks['aeo_headings_question'] = Check::make($passed, $points, 12, $msg, 'Around half of your H2/H3 headings should be questions or topic statements to signal answer intent to AI engines');

        // 4. aeo_faq_present (8) - explicit pairs are authoritative; otherwise detect "?" headings.
        $explicit = FaqExtractor::normalize($context->faqPairs);
        if ($explicit !== []) {
            $realPairs = $explicit;
            $faqCount = count($realPairs);
            $questionStyleOnly = 0;
        } else {
            $detected = FaqExtractor::fromHtml($html);
            $realPairs = FaqExtractor::strictOnly($detected);
            $faqCount = count($realPairs);
            $questionStyleOnly = count($detected) - $faqCount;
        }

        if ($faqCount >= 3) {
            $inRange = 0;
            foreach ($realPairs as $p) {
                $wc = Text::wordCount($p['answer']);
                if ($wc >= 20 && $wc <= 80) {
                    $inRange++;
                }
            }
            if (($inRange / $faqCount) >= 0.8) {
                $points = 8;
                $passed = true;
                $msg = "FAQ section has {$faqCount} entries with well-sized answers.";
            } else {
                $points = 4;
                $passed = 'partial';
                $msg = "FAQ section found ({$faqCount} entries) but most answers are outside the 20-80 word ideal range.";
            }
        } elseif ($faqCount > 0) {
            $points = 3;
            $passed = 'partial';
            $msg = "FAQ section has only {$faqCount} entries (3+ required for full credit).";
        } elseif ($questionStyleOnly > 0) {
            $points = 0;
            $passed = false;
            $msg = "{$questionStyleOnly} question-style headings found - add a real FAQ block (3+ Q&As ending in \"?\") for full credit.";
        } else {
            $points = 0;
            $passed = false;
            $msg = 'No FAQ section detected. Add 3+ question-answer pairs.';
        }
        $score += $points;
        $checks['aeo_faq_present'] = Check::make($passed, $points, 8, $msg, 'A real FAQ block (questions ending in "?") with 3+ well-sized answers (20-80 words each) is the strongest AEO signal. Question-style section headings do not count.');

        // 5. aeo_faq_schema_valid (6)
        if ($faqCount >= 3) {
            $points = 6;
            $passed = true;
            $msg = 'FAQPage JSON-LD schema can be generated. Note: Google removed FAQ rich results in 2026; the schema now serves AI parsing only.';
        } else {
            $points = 0;
            $passed = false;
            $msg = 'FAQ schema inactive - requires 3+ FAQ entries. Note: Google removed FAQ rich results in 2026.';
        }
        $score += $points;
        $checks['aeo_faq_schema_valid'] = Check::make($passed, $points, 6, $msg, 'FAQPage JSON-LD is now parse-only for AI engines - Google removed FAQ rich results in 2026. Still worth having for AI extraction.');

        // ── CONTENT FORMAT (46) ──────────────────────────────────────

        // 6. aeo_extractable_block (10)
        if (str_contains($html, '<table') || str_contains($html, '<ol') || str_contains($html, '<dl')) {
            $points = 10;
            $passed = true;
            $msg = 'Found highly extractable block (table, ordered list, or definition list).';
        } elseif (str_contains($html, '<ul')) {
            $points = 5;
            $passed = 'partial';
            $msg = 'Found unordered list - add a table or ordered list for stronger extractability.';
        } else {
            $points = 0;
            $passed = false;
            $msg = 'No extractable blocks found. Add a table, ordered list, or definition list.';
        }
        $score += $points;
        $checks['aeo_extractable_block'] = Check::make($passed, $points, 10, $msg, 'Tables, ordered lists, and definition lists are the most AI-extractable content formats');

        // 7. aeo_definition_block (8) - a self-contained 30-150 word paragraph near the top.
        $paragraphs = [];
        if (preg_match_all('/<p\b[^>]*>(.*?)<\/p>/is', $html, $pm)) {
            $paragraphs = array_map(static fn (string $p): string => trim(Text::stripTags($p)), array_slice($pm[1], 0, 6));
            $paragraphs = array_values(array_filter($paragraphs, static fn (string $t): bool => $t !== ''));
        }
        if ($paragraphs === []) {
            $plain = trim(Text::stripTags($html));
            $blocks = preg_split('/\n{2,}/', $plain) ?: [];
            $paragraphs = array_slice(array_values(array_filter(array_map('trim', $blocks))), 0, 6);
        }

        $found = false;
        $reason = '';
        foreach (array_slice($paragraphs, 0, 4) as $paragraph) {
            $pw = Text::wordCount($paragraph);
            $endsClean = (bool) preg_match('/[.!?][\s"\')\]]*$/u', $paragraph);
            $sentenceMarks = preg_match_all('/[.!?]/', $paragraph);
            if ($pw >= 30 && $pw <= 150 && ($endsClean || $sentenceMarks >= 2)) {
                $found = true;
                $reason = "Found a self-contained summary paragraph ({$pw} words) near the top - ideal for AI extraction.";
                break;
            }
        }
        if ($found) {
            $points = 8;
            $passed = true;
            $msg = $reason;
        } else {
            $points = 0;
            $passed = false;
            $msg = 'No self-contained summary paragraph (30-150 words) found near the top. Add a standalone opening paragraph an AI can quote on its own.';
        }
        $score += $points;
        $checks['aeo_definition_block'] = Check::make($passed, $points, 8, $msg, 'A standalone definition sentence near the top (e.g. "X is...") helps AI extract a chunk-independent answer');

        // 8. aeo_sentence_length (8)
        $avg = $content->avgSentenceLength;
        $avgText = number_format($avg, 1);
        if ($avg <= 0) {
            $points = 0;
            $passed = false;
            $msg = 'No sentences found to check length.';
        } elseif ($avg <= 20) {
            $points = 8;
            $passed = true;
            $msg = "Average sentence length is optimal ({$avgText} words).";
        } elseif ($avg <= 25) {
            $points = 4;
            $passed = 'partial';
            $msg = "Average sentence length is {$avgText} words (aim under 20).";
        } else {
            $points = 0;
            $passed = false;
            $msg = "Average sentence length is too long ({$avgText} words). Keep under 20 words.";
        }
        $score += $points;
        $checks['aeo_sentence_length'] = Check::make($passed, $points, 8, $msg, 'Mean sentence length under 20 words improves voice readability and AI answer extraction accuracy');

        // 9. aeo_freshness (8)
        $updated = $context->freshnessTimestamp();
        $now = $context->currentTime();
        $days = (int) floor(($now - $updated) / 86400);
        $ago = Text::humanTimeDiff($updated, $now);
        if ($days <= 365) {
            $points = 8;
            $passed = true;
            $msg = "Content is fresh (last updated {$ago} ago).";
        } elseif ($days <= 730) {
            $points = 4;
            $passed = 'partial';
            $msg = "Content is moderately fresh (last updated {$ago} ago). Update to maintain AEO freshness.";
        } else {
            $points = 0;
            $passed = false;
            $msg = "Content is outdated for AEO (last updated {$ago} ago). AI engines prefer recent content.";
        }
        $score += $points;
        $checks['aeo_freshness'] = Check::make($passed, $points, 8, $msg, 'Answer engines prefer recently updated content - update every 12 months for full AEO freshness credit');

        // 10. aeo_schema_present (6)
        if ($context->articleSchema) {
            $points = 6;
            $passed = true;
            $msg = 'Article schema is emitted for this content.';
        } else {
            $points = 0;
            $passed = false;
            $msg = 'Article schema is not emitted for this content type.';
        }
        $score += $points;
        $checks['aeo_schema_present'] = Check::make($passed, $points, 6, $msg, 'Article and author schema help AI engines understand content type and author authority for citation decisions');

        // 11. aeo_author_trust (6)
        $bioWords = Text::wordCount($context->authorBio);
        $bylineVisible = ($context->authorName !== '' && stripos($content->plainText, $context->authorName) !== false) || $context->authorBoxActive;
        if ($bylineVisible && $bioWords >= 50) {
            $points = 6;
            $passed = true;
            $msg = 'Author byline visible and bio is configured (50+ words).';
        } elseif ($bylineVisible || $bioWords >= 20) {
            $points = 3;
            $passed = 'partial';
            $msg = 'Partial author trust: either the byline is not visible in content or the bio is too short (need 50+ words).';
        } else {
            $points = 0;
            $passed = false;
            $msg = 'No visible author byline in content and no author bio. AI engines cannot verify authorship.';
        }
        $score += $points;
        $checks['aeo_author_trust'] = Check::make($passed, $points, 6, $msg, 'Visible author byline + configured bio establishes authorship trust for AI answer engines');

        // ── Intent check (10, optional) ──────────────────────────────
        $questions = array_values(array_filter(
            $context->aeoQuestions,
            static fn (mixed $q): bool => is_array($q) && ! empty($q['completion'])
        ));

        if ($questions === []) {
            $checks['aeo_intent_set'] = Check::make(
                false,
                0,
                10,
                'No Answer Engine Intent set. Declare at least 2 questions this page answers.',
                'Answer engines need to know what question your content answers. Setting intent unlocks this 10-point check.'
            );
        } else {
            $kwMatches = 0;
            $bodyMatches = 0;
            $totalQuestions = count($questions);
            $keywords = array_filter(array_merge([$context->focusKeyword], $context->supportingKeywords));

            foreach ($questions as $q) {
                $fullQuestion = strtolower((string) ($q['full_question'] ?? (($q['type'] ?? '') . ' ' . $q['completion'] . '?')));

                foreach ($keywords as $keyword) {
                    if ($keyword !== '' && stripos($fullQuestion, strtolower($keyword)) !== false) {
                        $kwMatches++;
                        break;
                    }
                }

                $terms = array_filter(
                    preg_split('/\s+/', strtolower((string) $q['completion'])) ?: [],
                    static fn (string $t): bool => strlen($t) > 3
                );
                $hits = 0;
                foreach (array_slice($terms, 0, 3) as $term) {
                    if (stripos($content->plainText, $term) !== false) {
                        $hits++;
                    }
                }
                if ($hits >= min(2, count($terms))) {
                    $bodyMatches++;
                }
            }

            $ratio = (($kwMatches / $totalQuestions) + ($bodyMatches / $totalQuestions)) / 2;
            $points = (int) round($ratio * 10);
            $passed = $ratio >= 0.8 ? true : ($ratio >= 0.4 ? 'partial' : false);
            $checks['aeo_intent_set'] = Check::make(
                $passed,
                $points,
                10,
                "Intent set ({$totalQuestions} questions). {$kwMatches}/{$totalQuestions} contain focus/supporting keywords. {$bodyMatches}/{$totalQuestions} addressed in body.",
                'Intent questions should contain your focus keyword and be clearly answered in the content body.'
            );
            $score += $points;
        }

        // ── Gate: noindex caps AEO at 40 ─────────────────────────────
        $final = min(100, $score);
        $gated = false;
        if ($context->noindex && $final > 40) {
            $final = 40;
            $gated = true;
        }

        return new MatrixResult('aeo', $final, $checks, $gated);
    }
}
