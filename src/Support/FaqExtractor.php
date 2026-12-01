<?php

declare(strict_types=1);

namespace Triomize\LaravelSeo\Support;

/**
 * Finds question/answer pairs in content HTML.
 *
 * A pair is "strict" (a real FAQ entry) only when the heading contains a
 * literal "?". Headings such as "How we tested" are question-*style* headings
 * and are returned with strict = false, so they are never counted as FAQs.
 */
final class FaqExtractor
{
    private const INTERROGATIVES = ['what', 'how', 'why', 'when', 'which', 'who', 'where'];

    /**
     * @return list<array{question: string, answer: string, strict: bool}>
     */
    public static function fromHtml(string $html): array
    {
        $pairs = [];
        $parts = preg_split('/(<h[2-4][^>]*>.*?<\/h[2-4]>)/is', $html, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [];

        $question = '';
        $strict = false;

        foreach ($parts as $part) {
            if (trim($part) === '') {
                continue;
            }

            if (preg_match('/<h([2-4])[^>]*>(.*?)<\/h\1>/is', $part, $m)) {
                $text = trim(html_entity_decode(Text::stripTags($m[2]), ENT_QUOTES | ENT_HTML5, 'UTF-8'));

                $hasQuestionMark = str_contains($text, '?');
                $firstWord = strtolower(explode(' ', $text)[0] ?? '');

                if ($hasQuestionMark || in_array($firstWord, self::INTERROGATIVES, true)) {
                    $question = $text;
                    $strict = $hasQuestionMark;
                } else {
                    $question = '';
                    $strict = false;
                }

                continue;
            }

            if ($question !== '') {
                $answer = trim(html_entity_decode(Text::stripTags($part), ENT_QUOTES | ENT_HTML5, 'UTF-8'));

                if ($answer !== '') {
                    $pairs[] = ['question' => $question, 'answer' => $answer, 'strict' => $strict];
                }

                $question = '';
                $strict = false;
            }
        }

        return $pairs;
    }

    /**
     * Only the real ("?"-terminated) pairs.
     *
     * @param  list<array{question: string, answer: string, strict: bool}>  $pairs
     * @return list<array{question: string, answer: string, strict: bool}>
     */
    public static function strictOnly(array $pairs): array
    {
        return array_values(array_filter($pairs, static fn (array $p): bool => ! empty($p['strict'])));
    }

    /**
     * Normalise explicit pairs (drops empty question/answer rows).
     *
     * @param  array<int, mixed>  $pairs
     * @return list<array{question: string, answer: string}>
     */
    public static function normalize(array $pairs): array
    {
        $out = [];

        foreach ($pairs as $pair) {
            $q = trim((string) ($pair['question'] ?? ''));
            $a = trim((string) ($pair['answer'] ?? ''));

            if ($q !== '' && $a !== '') {
                $out[] = ['question' => $q, 'answer' => $a];
            }
        }

        return $out;
    }
}
