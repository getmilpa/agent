<?php

/**
 * This file is part of Milpa Agent — long-running coding sessions for the Milpa PHP framework.
 *
 * (c) Rodrigo Vicente - TeamX Agency — https://teamx.agency <hola@teamx.agency>
 *
 * @license Apache-2.0
 *
 * @link    https://github.com/getmilpa/agent
 */

declare(strict_types=1);

namespace Milpa\Agent;

/**
 * Bounds decision `why` payloads inside the compacted operational-facts window without dropping
 * human decisions or losing audit provenance (greenhouse evidence/1318).
 *
 * Approval questions such as `sandbox:promote` store full file-diff previews (`lands[].shown`,
 * tens of kilobytes each) inside `why` for the human deciding at approval time. Carrying those
 * raw diff previews verbatim on every subsequent model call starved `calls`, `executions`,
 * `evidence`, and `workState` to zero and bloated the system summary past the model window.
 * The full `why` stays immutable in the `session.question_asked` event cited by `evidence`.
 *
 * @internal
 */
final class DecisionFacts
{
    /** Maximum characters kept for a single decision's `why` inside compacted operational facts. */
    public const MAX_COMPACTED_WHY_CHARS = 600;

    /**
     * Compact a decision `why` string for the compacted operational-facts projection.
     *
     * Short and null values return unchanged with no extra fields so existing short-decision and
     * null-budget projections stay byte-identical. Oversized values first strip bulky `lands[].shown`
     * diff previews when `why` is JSON, then clamp to `$limit` while declaring `whyChars` and
     * `whyTruncated: true`.
     *
     * @return array<string, mixed>
     */
    public static function compactWhy(?string $why, int $limit = self::MAX_COMPACTED_WHY_CHARS): array
    {
        if ($why === null) {
            return ['why' => null];
        }

        $chars = mb_strlen($why, 'UTF-8');
        if ($chars <= $limit) {
            return ['why' => $why];
        }

        $candidate = self::stripVerboseWhy($why);
        if (mb_strlen($candidate, 'UTF-8') > $limit) {
            $candidate = mb_substr($candidate, 0, $limit, 'UTF-8');
        }

        return [
            'why' => $candidate,
            'whyChars' => $chars,
            'whyTruncated' => true,
        ];
    }

    /**
     * Compact any oversized `decisions[].why` fields inside a pre-existing operational-facts block
     * before draining `calls`, `executions`, `evidence`, and `workState`.
     *
     * @param array<string, mixed> $facts
     *
     * @return array<string, mixed>
     */
    public static function compactOversized(array $facts): array
    {
        $decisions = $facts['decisions'] ?? null;
        if (!\is_array($decisions) || $decisions === []) {
            return $facts;
        }

        $changed = false;
        foreach ($decisions as $i => $decision) {
            if (!\is_array($decision) || !\is_string($decision['why'] ?? null)) {
                continue;
            }
            $why = $decision['why'];
            $chars = mb_strlen($why, 'UTF-8');
            if ($chars <= self::MAX_COMPACTED_WHY_CHARS) {
                continue;
            }
            $compacted = self::compactWhy($why);
            $decision['why'] = $compacted['why'];
            $decision['whyChars'] = \is_int($decision['whyChars'] ?? null) ? $decision['whyChars'] : $chars;
            $decision['whyTruncated'] = true;
            $decisions[$i] = $decision;
            $changed = true;
        }

        if ($changed) {
            $facts['decisions'] = $decisions;
        }

        return $facts;
    }

    /**
     * Last-resort fit after all droppable lists and open trials are exhausted: elide `why` bodies
     * from the oldest decisions first while keeping every decision's identity, question, answer,
     * actor, and evidence references intact.
     *
     * @param array<string, mixed> $facts
     *
     * @return array<string, mixed>
     */
    public static function elideWhyToFit(array $facts, int $maxBytes): array
    {
        $decisions = $facts['decisions'] ?? null;
        if (!\is_array($decisions) || $decisions === []) {
            return $facts;
        }

        foreach ($decisions as $i => $decision) {
            if (!\is_array($decision) || !\is_string($decision['why'] ?? null) || $decision['why'] === '') {
                continue;
            }
            $decision['whyChars'] = \is_int($decision['whyChars'] ?? null)
                ? $decision['whyChars']
                : mb_strlen($decision['why'], 'UTF-8');
            $decision['why'] = null;
            $decision['whyElided'] = true;
            unset($decision['whyTruncated']);
            $decisions[$i] = $decision;
            $facts['decisions'] = $decisions;
            $facts['note'] ??= 'query session facts for older operations';

            if (\strlen(FactualSummarizer::encodeFacts($facts)) <= $maxBytes) {
                return $facts;
            }
        }

        return $facts;
    }

    /**
     * Remove bulky inline diff preview bodies (`lands[].shown`) from JSON `why` payloads while
     * keeping operation metadata, digests, and touched file paths.
     */
    private static function stripVerboseWhy(string $why): string
    {
        $decoded = json_decode($why, true);
        if (!\is_array($decoded) || !\is_array($decoded['lands'] ?? null)) {
            return $why;
        }

        $stripped = false;
        foreach ($decoded['lands'] as $i => $entry) {
            if (\is_array($entry) && \array_key_exists('shown', $entry)) {
                unset($entry['shown']);
                $decoded['lands'][$i] = $entry;
                $stripped = true;
            }
        }
        if (!$stripped) {
            return $why;
        }

        $encoded = json_encode($decoded, \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES | \JSON_INVALID_UTF8_SUBSTITUTE);

        return \is_string($encoded) ? $encoded : $why;
    }
}
