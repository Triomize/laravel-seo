<?php

declare(strict_types=1);

namespace Triomize\LaravelSeo\Analyzers;

/**
 * Parses robots.txt and reports whether known AI crawlers are allowed.
 *
 * Priority crawlers (blocking any has high impact): GPTBot, ClaudeBot, PerplexityBot,
 * Google-Extended, OAI-SearchBot. Also checked: ChatGPT-User, Claude-User,
 * Claude-SearchBot, Perplexity-User, CCBot. A blanket "Disallow: /" under
 * "User-agent: *" blocks all of them.
 */
final class RobotsAnalyzer
{
    public const PRIORITY = ['gptbot', 'claudebot', 'perplexitybot', 'google-extended', 'oai-searchbot'];

    public const BOTS = [
        'gptbot', 'oai-searchbot', 'chatgpt-user',
        'claudebot', 'claude-user', 'claude-searchbot',
        'perplexitybot', 'perplexity-user',
        'google-extended',
        'ccbot',
    ];

    /**
     * @return array{bots: array<string, bool>, blanket_disallow: bool, blocked_priority: int}
     *         bots: crawler name => true when allowed.
     */
    public function check(?string $robotsTxt): array
    {
        $bots = array_fill_keys(self::BOTS, true);
        $blanket = false;

        $content = trim((string) $robotsTxt);
        if ($content === '') {
            return ['bots' => $bots, 'blanket_disallow' => false, 'blocked_priority' => 0];
        }

        // Collect Disallow paths per user-agent group.
        $groups = array_fill_keys(array_merge(['*'], self::BOTS), []);
        $currentAgents = [];
        $lastWasAgent = false;

        foreach (explode("\n", str_replace("\r", '', $content)) as $line) {
            $line = trim((string) preg_replace('/#.*/', '', $line));

            if ($line === '') {
                $lastWasAgent = false;

                continue;
            }

            if (preg_match('/^User-agent:\s*(.*)$/i', $line, $m)) {
                if ($currentAgents !== [] && ! $lastWasAgent) {
                    $currentAgents = [];
                }
                $agent = strtolower(trim($m[1]));
                $currentAgents[] = $agent;
                $groups[$agent] ??= [];
                $lastWasAgent = true;

                continue;
            }

            $lastWasAgent = false;

            if (preg_match('/^Disallow:\s*(.*)$/i', $line, $m)) {
                $path = trim($m[1]);
                foreach ($currentAgents as $agent) {
                    $groups[$agent][] = $path;
                }
            }
        }

        $blocksEverything = static function (array $paths): bool {
            foreach ($paths as $path) {
                if ($path === '/' || $path === '/*' || $path === '*') {
                    return true;
                }
            }

            return false;
        };

        if ($blocksEverything($groups['*'])) {
            $blanket = true;
            foreach (self::BOTS as $bot) {
                $bots[$bot] = false;
            }
        }

        foreach (self::BOTS as $bot) {
            if (! empty($groups[$bot])) {
                $bots[$bot] = ! $blocksEverything($groups[$bot]);
            }
        }

        $blockedPriority = count(array_filter(
            self::PRIORITY,
            static fn (string $bot): bool => $bots[$bot] === false
        ));

        return ['bots' => $bots, 'blanket_disallow' => $blanket, 'blocked_priority' => $blockedPriority];
    }
}
