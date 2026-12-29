<?php

/**
 * This file is part of Milpa Agent — governed agent sessions for the Milpa PHP framework.
 *
 * (c) Rodrigo Vicente - TeamX Agency — https://teamx.agency <hola@teamx.agency>
 *
 * @license Apache-2.0
 *
 * @link    https://github.com/getmilpa/agent
 */

declare(strict_types=1);

namespace Milpa\Agent\Tests;

use Milpa\Agent\Compactor;
use Milpa\Agent\Session;
use Milpa\Agent\SessionStore;
use Milpa\Agent\Todo;
use Milpa\Agent\WindowMessageClass;
use Milpa\EventStore\InMemoryEventStore;
use PHPUnit\Framework\TestCase;

/**
 * THE SUMMARY, THE BRIEFING AND THE ELISION MARKER ARE DATA ABOUT THE SESSION, NOT INSTRUCTIONS.
 *
 * Chat templates hoist every `system` message into the one block that opens the prompt, ahead of the
 * tool catalogue. A projection in that role is therefore rewritten at the very start of the request
 * each time the session compacts, and a prefix cache loses the whole catalogue with it. In the user
 * channel the same text sits where it was composed: after everything that did not change.
 */
final class WhatTheSessionProjectsIsNeverASystemMessageTest extends TestCase
{
    private const SUMMARY = 'Summary of what already happened in this session:';
    private const BRIEFING = 'Plan of this session:';
    private const ELISION = '[window budget:';

    /** A context small enough that the retained turns cannot all be composed. */
    private const TIGHT_CONTEXT = 2000;

    /** A real compaction, with a plan and a task still open and no budget declared. */
    public function testACompactedSessionProjectsItsSummaryAndBriefingAsUserMessages(): void
    {
        $session = $this->compactedSession();
        $window = $session->classifiedWindow();

        self::assertSame(
            [['user', WindowMessageClass::Summary->value], ['user', WindowMessageClass::Briefing->value]],
            [$this->declaredAs($window, self::SUMMARY), $this->declaredAs($window, self::BRIEFING)],
        );
        $this->assertNoSystemMessage($session, null);
    }

    /** The third projection only exists under a budget; here the three of them travel together. */
    public function testTheElisionMarkerIsAUserMessageBesideTheOtherTwo(): void
    {
        $session = $this->compactedSession();
        $window = $session->classifiedWindow(self::TIGHT_CONTEXT);

        self::assertSame(
            [
                ['user', WindowMessageClass::Summary->value],
                ['user', WindowMessageClass::Briefing->value],
                ['user', WindowMessageClass::Briefing->value],
            ],
            [
                $this->declaredAs($window, self::SUMMARY),
                $this->declaredAs($window, self::BRIEFING),
                $this->declaredAs($window, self::ELISION),
            ],
        );
        $this->assertNoSystemMessage($session, self::TIGHT_CONTEXT);
    }

    /** The marker alone: nothing compacted, no plan, so no other projection can stand in for it. */
    public function testTheElisionMarkerIsAUserMessageWhenItIsTheOnlyProjection(): void
    {
        $store = new SessionStore(new InMemoryEventStore());
        $store->start('s1', 'x');
        $this->talk($store, 1, 30);
        $session = $store->load('s1') ?? self::fail('no session');

        $window = $session->classifiedWindow(self::TIGHT_CONTEXT);

        self::assertStringStartsWith(self::ELISION, $window[0]['content']);
        self::assertSame(['user', WindowMessageClass::Briefing->value], [$window[0]['role'], $window[0]['class']]);
        $this->assertNoSystemMessage($session, self::TIGHT_CONTEXT);
    }

    private function compactedSession(): Session
    {
        $store = new SessionStore(new InMemoryEventStore());
        $store->start('s1', 'x');
        $store->setPlan('s1', '1. entity  2. controller');
        $store->setTodo('s1', new Todo('t1', 'the controller'));
        $this->talk($store, 1, 40);
        $session = $store->load('s1') ?? self::fail('no session');
        self::assertNotNull((new Compactor(maxTurns: 30, keepRecent: 20))->compactIfNeeded($store, $session));

        return $store->load('s1') ?? self::fail('the compacted session did not load');
    }

    private function talk(SessionStore $store, int $from, int $to): void
    {
        for ($i = $from; $i <= $to; ++$i) {
            $store->recordTurn('s1', $i % 2 === 0 ? 'assistant' : 'user', "turn {$i} " . str_repeat('c', 390));
        }
    }

    /**
     * The role and class of the one message that opens with `$label` — it fails when there is none.
     *
     * @param list<array{role: string, content: string, class: string}> $window
     *
     * @return array{string, string}
     */
    private function declaredAs(array $window, string $label): array
    {
        $found = array_values(array_filter(
            $window,
            static fn (array $message): bool => str_starts_with($message['content'], $label),
        ));
        self::assertCount(1, $found, "the window must carry exactly one message opening with «{$label}»");

        return [$found[0]['role'], $found[0]['class']];
    }

    private function assertNoSystemMessage(Session $session, ?int $contextTokens): void
    {
        self::assertNotContains('system', array_column($session->classifiedWindow($contextTokens), 'role'));
        self::assertNotContains('system', array_column($session->window($contextTokens), 'role'));
    }
}
