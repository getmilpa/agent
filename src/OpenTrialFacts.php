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

use Milpa\EventStore\Event;

/**
 * The trial work a session has recorded and has not yet promoted or discarded.
 * Paths describe observations across runs, without claiming a current diff or a host write.
 *
 * @internal
 */
final class OpenTrialFacts
{
    private const MAX_PATHS = 24;
    private const MAX_BYTES = 2048;

    /**
     * Fold the full stream, including outcomes after the turn cut. Reinsert each run at the
     * end so the oldest last activity comes first and the most recent workspace survives longest.
     *
     * @param list<Event> $events
     *
     * @return array<string, mixed> optional fields for the operational facts block
     */
    public static function project(array $events, int $throughSeq): array
    {
        $latest = [];
        $paths = [];
        foreach ($events as $event) {
            $id = $event->payload['workspace'] ?? null;
            if (!\is_string($id) || $id === '') {
                continue;
            }
            if (\in_array($event->type, [SessionEvent::TrialPromoted->value, SessionEvent::TrialDiscarded->value], true)) {
                unset($latest[$id], $paths[$id]);
            } elseif (self::isRun($event)) {
                unset($latest[$id]);
                $latest[$id] = $event;
                $paths[$id] ??= [];
                self::observe($paths[$id], $event->payload['report']);
            }
        }

        $trials = [];
        $elided = 0;
        foreach ($latest as $id => $run) {
            $trial = self::entry($run, array_keys($paths[$id]), $throughSeq);
            if ($trial === null) {
                ++$elided;
            } else {
                $trials[] = $trial;
            }
        }

        return array_filter(['openTrials' => $trials, 'openTrialsElided' => $elided]);
    }

    private static function isRun(Event $event): bool
    {
        return $event->type === SessionEvent::TrialRunRecorded->value
            && \is_string($event->payload['operation'] ?? null)
            && $event->payload['operation'] !== ''
            && \is_array($event->payload['report'] ?? null);
    }

    /**
     * Both the original digest map and the current status map identify files by key alone.
     *
     * @param array<string, true>      $paths
     * @param array<int|string, mixed> $report
     */
    private static function observe(array &$paths, array $report): void
    {
        foreach (array_keys($report) as $path) {
            if (\is_string($path) && $path !== '') {
                $paths[$path] = true;
            }
        }
    }

    /**
     * @param list<string> $paths
     *
     * @return array<string, mixed>|null null if even the identifier alone exceeds the entry cap
     */
    private static function entry(Event $run, array $paths, int $throughSeq): ?array
    {
        sort($paths, \SORT_STRING);

        $trial = [
            'workspace' => $run->payload['workspace'],
            'lastSeq' => $run->seq,
            'lastOperation' => $run->payload['operation'],
            'changedPaths' => $paths,
            'behindCut' => $run->seq <= $throughSeq,
        ];
        if (\count($paths) <= self::MAX_PATHS && self::encodedBytes($trial) <= self::MAX_BYTES) {
            return $trial;
        }

        $trial = self::limitPaths($trial, self::MAX_BYTES);
        if (self::encodedBytes($trial) <= self::MAX_BYTES) {
            return $trial;
        }

        $id = ['workspace' => $trial['workspace']];

        return self::encodedBytes($id) <= self::MAX_BYTES ? $id : null;
    }

    /**
     * Keep whole paths and count any earlier elision when a stored summary is fitted again.
     *
     * @param array<string, mixed> $trial
     *
     * @return array<string, mixed>
     */
    private static function limitPaths(array $trial, int $bytes): array
    {
        $paths = $trial['changedPaths'] ?? null;
        if (!\is_array($paths) || $paths === []) {
            return $trial;
        }
        $trial['changedPaths'] = [];
        $trial['changedPathsElided'] = \count($paths) + ($trial['changedPathsElided'] ?? 0);
        foreach ($paths as $path) {
            if (\count($trial['changedPaths']) === self::MAX_PATHS) {
                break;
            }
            if (!\is_string($path) || \strlen($path) > $bytes) {
                continue;
            }
            $trial['changedPaths'][] = $path;
            --$trial['changedPathsElided'];
            if (self::encodedBytes($trial) > $bytes) {
                array_pop($trial['changedPaths']);
                ++$trial['changedPathsElided'];
            }
        }

        return $trial;
    }

    /**
     * After the ordinary lists are exhausted, remove paths from the oldest trials first,
     * then whole workspaces. An identifier is always kept intact or counted as omitted.
     *
     * @param array<string, mixed> $facts
     *
     * @return array<string, mixed>
     */
    public static function fit(array $facts, int $maxBytes): array
    {
        $trials = $facts['openTrials'] ?? null;
        if (!\is_array($trials) || $trials === [] || !array_is_list($trials)) {
            return $facts;
        }
        $excess = self::encodedBytes($facts) - $maxBytes;
        foreach ($trials as $i => $trial) {
            if (!self::hasWorkspace($trial)) {
                return $facts;
            }
            $bytes = self::encodedBytes($trial);
            $short = self::limitPaths($trial, $bytes - $excess);
            $saved = $bytes - self::encodedBytes($short);
            if ($saved <= 0) {
                // A short path can cost less than the marker that would replace it.
                continue;
            }
            $facts['openTrials'][$i] = $short;
            $excess -= $saved;
            if ($excess <= 0) {
                return $facts;
            }
        }

        return self::keepRecent($facts, $maxBytes, $excess);
    }

    /** A stored summary may come from another writer. Never synthesize a missing ID. */
    private static function hasWorkspace(mixed $trial): bool
    {
        return \is_array($trial)
            && \is_string($trial['workspace'] ?? null)
            && $trial['workspace'] !== ''
            && \is_int($trial['changedPathsElided'] ?? 0);
    }

    /**
     * @param array<string, mixed> $facts
     *
     * @return array<string, mixed>
     */
    private static function keepRecent(array $facts, int $maxBytes, int $excess): array
    {
        $elided = $facts['openTrialsElided'] ?? 0;
        if (!\is_int($elided)) {
            return $facts;
        }
        $trials = $facts['openTrials'];
        $last = array_key_last($trials);
        foreach ($trials as $i => $trial) {
            if ($i === $last) {
                break;
            }
            // Each removed entry saves its encoded bytes and one comma. Only re-encode the
            // block when it might fit, counting the elision marker at its actual width.
            $excess -= self::encodedBytes($trial) + 1;
            $facts['openTrialsElided'] = ++$elided;
            if ($excess > 0) {
                continue;
            }
            $facts['openTrials'] = \array_slice($trials, $i + 1);
            if (self::encodedBytes($facts) <= $maxBytes) {
                return $facts;
            }
        }

        $facts['openTrials'] = [['workspace' => $trials[$last]['workspace']]];
        if (self::encodedBytes($facts) > $maxBytes) {
            unset($facts['openTrials']);
            $facts['openTrialsElided'] = ++$elided;
        }

        return $facts;
    }

    /** @param array<string, mixed> $value */
    private static function encodedBytes(array $value): int
    {
        return \strlen(FactualSummarizer::encodeFacts($value));
    }
}
