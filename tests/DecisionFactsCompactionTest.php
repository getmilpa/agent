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

namespace Milpa\Agent\Tests;

use Milpa\Agent\Compactor;
use Milpa\Agent\DecisionFacts;
use Milpa\Agent\Evidence;
use Milpa\Agent\FactualSummarizer;
use Milpa\Agent\PendingQuestion;
use Milpa\Agent\SessionFacts;
use Milpa\Agent\SessionStore;
use Milpa\Agent\WindowBudget;
use Milpa\EventStore\InMemoryEventStore;
use PHPUnit\Framework\TestCase;

/**
 * Regression & negative-control suite for greenhouse evidence/1318:
 * unbounded `decisions[].why` diff previews (`lands[].shown`) bloated the compacted system
 * summary to >230 KB, starving `calls`, `executions`, `evidence`, and `workState` to zero.
 */
final class DecisionFactsCompactionTest extends TestCase
{
    public function testLargePromoteDecisionsAreCompactedWithoutStarvingOperationalFacts(): void
    {
        $events = new InMemoryEventStore();
        $store = new SessionStore($events);
        $store->start('s1318', 'build multi-tenant app');

        $largeShown = "+<?php\n" . str_repeat("// generated operation body line\n", 600);
        $fullWhy = json_encode([
            'operation' => 'sandbox:promote',
            'arguments' => ['workspace' => 'w9e0f600d8d18ae5e', 'session' => 's1318'],
            'digest' => 'diff:' . str_repeat('a', 64),
            'lands' => [
                ['path' => 'src/Plugins/Workouts/Operations/CreateWorkout.php', 'status' => 'added', 'sha256' => str_repeat('b', 64), 'shown' => $largeShown],
            ],
            'because' => 'a person says yes to these exact changes',
        ], \JSON_UNESCAPED_SLASHES | \JSON_THROW_ON_ERROR);
        self::assertGreaterThan(18_000, mb_strlen($fullWhy, 'UTF-8'));

        for ($i = 1; $i <= 16; ++$i) {
            $store->ask('s1318', new PendingQuestion(
                'perm:sandbox:promote',
                "Promote trial #{$i}?",
                ['yes', 'no'],
                reason: 'permission',
                why: $fullWhy,
            ));
            $store->answer('s1318', 'perm:sandbox:promote', 'yes');
        }
        for ($i = 1; $i <= 20; ++$i) {
            $store->recordToolCall('s1318', 'test', ['filter' => "Suite{$i}"], '{"ok":true}', true, false, 11);
        }
        $store->recordExecution('s1318', 'sandbox:promote', null, 'agent', null, 'sha256:abc');
        $store->recordEvidence('s1318', Evidence::artifact('ev-1', 'src/Plugins/Workouts/Operations/CreateWorkout.php'));
        for ($i = 1; $i <= 30; ++$i) {
            $store->recordTurn('s1318', $i % 2 === 0 ? 'assistant' : 'user', "turn {$i}");
        }

        $session = $store->load('s1318') ?? self::fail('session missing');
        $summary = (new Compactor(maxTurns: 20, keepRecent: 6, windowBudget: 128_000))
            ->compactIfNeeded($store, $session);
        self::assertNotNull($summary);

        $budget = new WindowBudget(128_000);
        self::assertLessThanOrEqual(
            $budget->chars($budget->proseTokens + $budget->factsTokens),
            mb_strlen($summary, 'UTF-8'),
            'compacted summary with 16 large promote decisions must stay well within the declared window budget',
        );

        $factsPos = mb_strpos($summary, FactualSummarizer::FACTS_LABEL);
        self::assertNotFalse($factsPos);
        $facts = json_decode(mb_substr($summary, $factsPos + mb_strlen(FactualSummarizer::FACTS_LABEL)), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($facts);

        // Every human decision survives with its identity, answer, and evidence intact, while `why` is bounded.
        self::assertCount(16, $facts['decisions']);
        foreach ($facts['decisions'] as $decision) {
            self::assertSame('perm:sandbox:promote', $decision['id']);
            self::assertSame('yes', $decision['answer']);
            self::assertIsString($decision['why']);
            self::assertLessThanOrEqual(DecisionFacts::MAX_COMPACTED_WHY_CHARS, mb_strlen($decision['why'], 'UTF-8'));
            self::assertStringNotContainsString('generated operation body line', $decision['why']);
            self::assertStringContainsString('diff:' . str_repeat('a', 64), $decision['why']);
            self::assertSame(mb_strlen($fullWhy, 'UTF-8'), $decision['whyChars']);
            self::assertTrue($decision['whyTruncated']);
        }

        // Continuity facts are NOT starved to zero!
        self::assertNotEmpty($facts['calls'], 'calls must survive compaction when decisions carry large promote diffs');
        self::assertNotEmpty($facts['executions']);
        self::assertNotEmpty($facts['evidence']);

        // Negative control: narrow recovery query `lastDecision()` STILL returns the complete verbatim `why`.
        $last = SessionFacts::of($events, 's1318')->lastDecision();
        self::assertTrue($last['ok']);
        self::assertSame($fullWhy, $last['decision']['why']);
        self::assertArrayNotHasKey('whyTruncated', $last['decision']);
    }

    public function testShortAndNullWhyRemainByteIdenticalWithNoExtraFields(): void
    {
        self::assertSame(['why' => null], DecisionFacts::compactWhy(null));
        self::assertSame(['why' => '{"operation":"capabilities:enable"}'], DecisionFacts::compactWhy('{"operation":"capabilities:enable"}'));

        $plainLarge = str_repeat('x', 1500);
        $clamped = DecisionFacts::compactWhy($plainLarge);
        self::assertSame(str_repeat('x', DecisionFacts::MAX_COMPACTED_WHY_CHARS), $clamped['why']);
        self::assertSame(1500, $clamped['whyChars']);
        self::assertTrue($clamped['whyTruncated']);
    }

    public function testPreFixBloatedSummaryIsReboundWithoutDroppingCallsAndElidesWhyOnlyAsLastResort(): void
    {
        $hugeWhy = json_encode([
            'operation' => 'sandbox:promote',
            'digest' => 'diff:1234',
            'lands' => [['path' => 'src/A.php', 'status' => 'added', 'shown' => str_repeat('+line\n', 4000)]],
        ], \JSON_THROW_ON_ERROR);

        $decisions = [];
        for ($i = 1; $i <= 10; ++$i) {
            $decisions[] = [
                'id' => "perm:sandbox:promote",
                'question' => "Promote #{$i}?",
                'answer' => 'yes',
                'why' => $hugeWhy,
                'evidence' => ['question' => ['seq' => $i * 2], 'answer' => ['seq' => $i * 2 + 1]],
            ];
        }

        $oldSummary = "prose\n" . FactualSummarizer::FACTS_LABEL . FactualSummarizer::encodeFacts([
            'schema' => 'milpa.agent.operational-facts.v1',
            'session' => 'legacy',
            'calls' => [['seq' => 99, 'operation' => 'test', 'succeeded' => true]],
            'executions' => [],
            'decisions' => $decisions,
            'evidence' => [],
            'workState' => [],
        ]);

        $store = new SessionStore(new InMemoryEventStore());
        $store->start('legacy', 'x');
        $store->recordTurn('legacy', 'user', 'continue');
        $store->compact('legacy', $oldSummary, 0);
        $session = $store->load('legacy') ?? self::fail('session missing');

        $window = $session->classifiedWindow(16_000);
        $budget = new WindowBudget(16_000);
        self::assertLessThanOrEqual($budget->chars($budget->proseTokens + $budget->factsTokens), mb_strlen($window[0]['content'], 'UTF-8'));

        $factsPos = mb_strpos($window[0]['content'], FactualSummarizer::FACTS_LABEL);
        self::assertNotFalse($factsPos);
        $facts = json_decode(mb_substr($window[0]['content'], $factsPos + mb_strlen(FactualSummarizer::FACTS_LABEL)), true, flags: \JSON_THROW_ON_ERROR);
        self::assertCount(10, $facts['decisions']);
        self::assertCount(1, $facts['calls'], 'compacting oversized why first must rescue calls from starvation');
        self::assertTrue($facts['decisions'][0]['whyTruncated']);

        // Last-resort elision when decisions alone exceed a very tight cap: `why` elides oldest-first, decision records stay!
        $tight = FactualSummarizer::fitOperationalFacts($facts, 2_400);
        self::assertCount(10, $tight['decisions'], 'every human decision record must stay intact');
        self::assertNull($tight['decisions'][0]['why']);
        self::assertTrue($tight['decisions'][0]['whyElided']);
        self::assertSame('yes', $tight['decisions'][0]['answer']);
        self::assertLessThanOrEqual(2_400, \strlen(FactualSummarizer::encodeFacts($tight)));
    }
}
