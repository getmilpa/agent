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
 * Derives artifact lifecycle states (`planned`, `attempted`, `materialized`, `verified`,
 * `superseded`) strictly from recorded `session.tool_called` and `session.todo_changed` events.
 */
final class ArtifactWorkState
{
    /**
     * Lifecycle ranks from least to most proven. `superseded` sits below `verified` so
     * a card referencing one verified and one superseded artifact reads `superseded`.
     */
    private const WORK_STATE_RANK = [
        'planned' => 0,
        'attempted' => 1,
        'materialized' => 2,
        'superseded' => 3,
        'verified' => 4,
    ];

    /**
     * One lifecycle entry per artifact touched by calls, in first-touch order.
     *
     * @param list<Event> $events
     *
     * @return list<array<string, mixed>>
     */
    public static function all(array $events): array
    {
        /** @var list<array{identities: list<array{kind: string, value: string}>, calls: list<Event>}> $groups */
        $groups = [];
        foreach ($events as $event) {
            if ($event->type !== SessionEvent::ToolCalled->value) {
                continue;
            }
            $identities = array_values(array_unique(ArtifactIdentity::identities($event), \SORT_REGULAR));
            if ($identities === []) {
                continue;
            }

            $home = null;
            foreach ($groups as $i => $group) {
                if (ArtifactIdentity::identitiesOverlap($group['identities'], $identities)) {
                    $home = $i;

                    break;
                }
            }
            if ($home === null) {
                $groups[] = ['identities' => $identities, 'calls' => [$event]];

                continue;
            }
            foreach ($identities as $identity) {
                if (!\in_array($identity, $groups[$home]['identities'], true)) {
                    $groups[$home]['identities'][] = $identity;
                }
            }
            $groups[$home]['calls'][] = $event;
        }

        $entries = [];
        foreach ($groups as $group) {
            $entries[] = self::entry($events, $group['identities'], $group['calls']);
        }

        return $entries;
    }

    /**
     * Derive one named artifact's lifecycle entry, or null when nothing touched or planned it.
     *
     * @param list<Event> $events
     *
     * @return array<string, mixed>|null
     */
    public static function forArtifact(array $events, string $artifact): ?array
    {
        $calls = [];
        foreach ($events as $event) {
            if ($event->type === SessionEvent::ToolCalled->value && ArtifactIdentity::matches($event, $artifact)) {
                $calls[] = $event;
            }
        }

        $identities = [['kind' => 'name', 'value' => $artifact]];
        foreach ($calls as $call) {
            foreach (ArtifactIdentity::identities($call) as $identity) {
                if (!\in_array($identity, $identities, true)) {
                    $identities[] = $identity;
                }
            }
        }

        $entry = self::entry($events, $identities, $calls);
        if ($calls === [] && $entry['todos'] === []) {
            return null;
        }

        return $entry;
    }

    /**
     * Weakest derived work state among the artifacts mentioned by a todo, or null when none match.
     *
     * @param list<Event> $events
     *
     * @return array{state: string, artifact: string}|null
     */
    public static function forTodo(array $events, string $todoId): ?array
    {
        $weakest = null;
        foreach (self::all($events) as $entry) {
            if (!\in_array($todoId, $entry['todos'], true)) {
                continue;
            }
            $rank = self::WORK_STATE_RANK[$entry['state']] ?? 0;
            if ($weakest === null || $rank < $weakest['rank']) {
                $weakest = ['rank' => $rank, 'state' => $entry['state'], 'artifact' => $entry['artifact']['value']];
            }
        }

        return $weakest === null ? null : ['state' => $weakest['state'], 'artifact' => $weakest['artifact']];
    }

    /**
     * @param list<Event>                              $events
     * @param list<array{kind: string, value: string}> $identities
     * @param list<Event>                              $calls
     *
     * @return array<string, mixed>
     */
    private static function entry(array $events, array $identities, array $calls): array
    {
        $attempts = [];
        $materialization = null;
        $verification = null;
        foreach ($calls as $call) {
            $payload = $call->payload;
            $operation = \is_string($payload['tool'] ?? null) ? $payload['tool'] : '?';
            $decoded = ArtifactIdentity::decodeResult($payload['result'] ?? '');
            $succeeded = ArtifactIdentity::callSucceeded($payload, $decoded);
            $mutating = ($payload['mutating'] ?? false) === true;
            $onlyAsked = ($payload['awaitingConfirmation'] ?? null) === true;
            $attempts[] = [
                'seq' => $call->seq,
                'operation' => $operation,
                'succeeded' => $succeeded,
                'mutating' => $mutating,
                'awaitingConfirmation' => \is_bool($payload['awaitingConfirmation'] ?? null)
                    ? $payload['awaitingConfirmation']
                    : null,
            ];
            if ($mutating && $succeeded && !$onlyAsked) {
                $materialization = ['seq' => $call->seq, 'operation' => $operation];
            }
            $declaration = ArtifactIdentity::verificationDeclaration($call, $decoded);
            if ($declaration !== null) {
                $verification = ['seq' => $call->seq, 'operation' => $operation, 'verified' => $declaration['verified']];
            }
        }

        $supersededBy = null;
        if ($verification !== null && $verification['verified'] === true) {
            foreach ($calls as $call) {
                $payload = $call->payload;
                if ($call->seq <= $verification['seq']
                    || ($payload['mutating'] ?? false) !== true
                    || ($payload['awaitingConfirmation'] ?? null) === true
                ) {
                    continue;
                }
                $supersededBy = [
                    'seq' => $call->seq,
                    'operation' => \is_string($payload['tool'] ?? null) ? $payload['tool'] : '?',
                ];
            }
        }

        $planned = null;
        $todos = [];
        foreach ($events as $event) {
            if ($event->type !== SessionEvent::TodoChanged->value) {
                continue;
            }
            $todoId = \is_string($event->payload['id'] ?? null) ? $event->payload['id'] : '';
            $text = \is_string($event->payload['text'] ?? null) ? $event->payload['text'] : '';
            if ($todoId === '' || !ArtifactIdentity::textNamesAny($text, $identities)) {
                continue;
            }
            if ($planned === null) {
                $planned = ['todo' => $todoId, 'seq' => $event->seq];
            }
            if (!\in_array($todoId, $todos, true)) {
                $todos[] = $todoId;
            }
        }

        if ($supersededBy !== null) {
            $state = 'superseded';
        } elseif ($verification !== null && $verification['verified'] === true) {
            $state = 'verified';
        } elseif ($materialization !== null) {
            $state = 'materialized';
        } elseif ($attempts !== []) {
            $state = 'attempted';
        } else {
            $state = 'planned';
        }

        return [
            'artifact' => $identities[0],
            'identities' => $identities,
            'state' => $state,
            'planned' => $planned,
            'todos' => $todos,
            'attempts' => $attempts,
            'materialization' => $materialization,
            'verification' => $verification,
            'supersededBy' => $supersededBy,
        ];
    }
}
