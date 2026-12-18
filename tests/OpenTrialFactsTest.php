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
use Milpa\Agent\FactualSummarizer;
use Milpa\Agent\Session;
use Milpa\Agent\SessionEvent;
use Milpa\Agent\SessionFacts;
use Milpa\Agent\SessionStore;
use Milpa\Agent\WindowBudget;
use Milpa\EventStore\Event;
use Milpa\EventStore\InMemoryEventStore;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class OpenTrialFactsTest extends TestCase
{
    private InMemoryEventStore $events;
    private SessionStore $store;

    protected function setUp(): void
    {
        $this->events = new InMemoryEventStore();
        $this->store = new SessionStore($this->events);
        $this->store->start('s', 'Build a rentals plugin');
    }

    public function testTheOriginalProjectionIsByteIdenticalWithoutAnOpenTrial(): void
    {
        self::assertSame(
            '{"schema":"milpa.agent.operational-facts.v1","session":"s","throughSeq":1,"asOfSeq":1,'
            . '"calls":[],"executions":[],"decisions":[],"evidence":[],"workState":[]}',
            FactualSummarizer::encodeFacts($this->facts()),
        );
        self::assertSame($this->facts(), FactualSummarizer::fitOperationalFacts($this->facts(), 1));
        $this->store->recordToolCall('s', 'sandbox:promote', ['workspace' => 'w1'], '{"workspace":"w1"}');
        self::assertArrayNotHasKey('openTrials', $this->facts());
    }

    public function testRunsAccumulateOnlyObservedPathKeysAndTheLastRunDeterminesTheCut(): void
    {
        $first = $this->record('w1', 'make', ['z.php' => 'sha256:old', 'a.php' => 'sha256:a']);
        $last = $this->record('w1', 'implement', [
            'a.php' => ['status' => 'modified', 'sha256' => 'sha256:private'],
            'b.php' => ['status' => 'deleted', 'sha256' => null],
            '' => 'empty key', 0 => 'not a path',
        ]);
        $this->store->recordToolCall('s', 'sandbox:promote', ['workspace' => 'w1'], 'pending');
        $this->store->start('another', 'A different session');
        $this->store->recordTrialDiscard('another', ['workspace' => 'w1']);
        $next = $this->events->nextSeq();

        self::assertSame([[
            'workspace' => 'w1',
            'lastSeq' => $last,
            'lastOperation' => 'implement',
            'changedPaths' => ['a.php', 'b.php', 'z.php'],
            'behindCut' => false,
        ]], $this->facts($first)['openTrials']);
        self::assertTrue($this->facts($last)['openTrials'][0]['behindCut']);
        self::assertSame($next, $this->events->nextSeq());
    }

    #[TestWith([true])]
    #[TestWith([false])]
    public function testClosingEvenAfterTheCutRemovesTheWorkspaceAndItsPaths(bool $promoted): void
    {
        $cut = $this->record('w1', 'make', ['before.php' => 'sha256:before']);
        if ($promoted) {
            $this->store->recordTrialPromotion('s', ['workspace' => 'w1', 'paths' => ['before.php']]);
        } else {
            $this->store->recordTrialDiscard('s', ['workspace' => 'w1']);
        }
        self::assertArrayNotHasKey('openTrials', $this->facts($cut));

        $this->record('w1', 'test', []);
        self::assertSame([], $this->facts($cut)['openTrials'][0]['changedPaths']);
    }

    public function testOnlyTheOpenWorkspaceSurvivesAndActivityDeterminesOrder(): void
    {
        $this->record('w1', 'make', []);
        $this->record('w2', 'implement', []);
        $this->record('w3', 'make', []);
        $this->record('w1', 'test', ['remaining.php' => ['status' => 'added']]);
        self::assertSame(['w2', 'w3', 'w1'], array_column($this->facts()['openTrials'], 'workspace'));

        $this->store->recordTrialDiscard('s', ['workspace' => 'w3']);
        $this->store->recordTrialPromotion('s', ['workspace' => 'w2', 'paths' => []]);
        $trials = $this->facts()['openTrials'];
        self::assertSame(['w1'], array_column($trials, 'workspace'));
        self::assertSame(['remaining.php'], $trials[0]['changedPaths']);
    }

    public function testUnrelatedOrIncompleteEventsCannotAssertOrCloseAWorkspace(): void
    {
        $facts = SessionFacts::fromEvents('s', [
            new Event('s', SessionEvent::TrialRunRecorded->value, ['workspace' => 'w1', 'report' => []], 1),
            new Event('s', SessionEvent::TrialRunRecorded->value, ['operation' => 'test', 'report' => []], 2),
            new Event('s', SessionEvent::TrialRunRecorded->value, ['workspace' => 'w2', 'operation' => 'make', 'report' => []], 3),
            new Event('s', SessionEvent::TrialDiscarded->value, ['workspace' => null], 4),
            new Event('s', SessionEvent::Compacted->value, ['workspace' => 'w2'], 5),
        ])->operationalFacts(2);

        self::assertSame(['w2'], array_column($facts['openTrials'], 'workspace'));
        self::assertSame(3, $facts['openTrials'][0]['lastSeq']);
        self::assertSame(4, $facts['asOfSeq']);
    }

    public function testTheProjectionBoundsBothTheNumberOfPathsAndEncodedBytes(): void
    {
        $paths = [];
        for ($i = 29; $i >= 0; --$i) {
            $paths[] = sprintf('src/%02d.php', $i);
        }
        $this->record('w1', 'make', array_fill_keys($paths, 'sha256:a'));
        $long = array_map(static fn (string $path): string => str_repeat('é', 80) . $path, $paths);
        $this->record('w2', 'implement', array_fill_keys($long, 'sha256:b'));

        [$short, $wide] = $this->facts()['openTrials'];
        sort($paths, \SORT_STRING);
        self::assertSame(\array_slice($paths, 0, 24), $short['changedPaths']);
        self::assertSame(6, $short['changedPathsElided']);
        self::assertLessThanOrEqual(2048, \strlen(FactualSummarizer::encodeFacts($wide)));
        self::assertGreaterThan(6, $wide['changedPathsElided']);
        self::assertSame(30, \count($wide['changedPaths']) + $wide['changedPathsElided']);
        self::assertNotEmpty($wide['changedPaths']);
        self::assertSame([], array_diff($wide['changedPaths'], $long));
    }

    public function testTheModelSeesTheOpenTrialAcrossRepeatedCompactionUntilPromotion(): void
    {
        $id = 'w3a4dd2cde0fbaba0';
        $path = 'src/Plugins/Rentals/Booking.php';
        $this->record($id, 'make', [$path => ['status' => 'added']]);
        $compactor = new Compactor(maxTurns: 3, keepRecent: 1, maxTokens: 42_000, windowBudget: 18_432);
        for ($i = 0; $i < 90; ++$i) {
            $this->store->recordToolCall('s', 'source_read', ['path' => $path], str_repeat('x', 650));
        }
        $first = $this->windowFacts($this->compact($compactor), 18_432);
        self::assertGreaterThan(0, $first['elided']);
        self::assertSame($id, $first['openTrials'][0]['workspace']);
        self::assertTrue($first['openTrials'][0]['behindCut']);

        $last = $this->record($id, 'test', []);
        $again = $this->windowFacts($this->compact($compactor), 18_432);
        self::assertCount(1, $again['openTrials']);
        self::assertSame($last, $again['openTrials'][0]['lastSeq']);
        self::assertSame([$path], $again['openTrials'][0]['changedPaths']);

        $this->store->recordTrialPromotion('s', ['workspace' => $id, 'paths' => [$path]]);
        self::assertArrayNotHasKey('openTrials', $this->windowFacts($this->compact($compactor), 18_432));
    }

    public function testReboundingAnUnbudgetedSummaryTrimsPathsBeforeWorkspacesAndSparesDecisions(): void
    {
        $paths = array_fill_keys(array_map(static fn (int $i): string => str_repeat('x', 65) . $i, range(1, 30)), 'sha256:private');
        $this->record('w1', 'make', $paths);
        $this->record('w2', 'implement', $paths);
        $session = $this->compact(new Compactor(maxTurns: 3, keepRecent: 1));
        $full = $this->windowFacts($session, null);
        self::assertSame($this->facts($session->compactedThrough), $full);

        $smaller = $this->windowFacts($session, 4096);
        self::assertLessThanOrEqual((new WindowBudget(4096))->factsTokens * 4, \strlen(FactualSummarizer::encodeFacts($smaller)));
        self::assertGreaterThan(6, $smaller['openTrials'][0]['changedPathsElided']);
        self::assertSame($full['openTrials'][1], $smaller['openTrials'][1]);
        $decisions = [['id' => 'q1', 'answer' => 'yes']];
        $full['decisions'] = $decisions;
        $tight = FactualSummarizer::fitOperationalFacts($full, 415);
        self::assertLessThanOrEqual(415, \strlen(FactualSummarizer::encodeFacts($tight)));
        self::assertSame(['w2'], array_column($tight['openTrials'], 'workspace'));
        self::assertSame(1, $tight['openTrialsElided']);
        self::assertSame(30, $tight['openTrials'][0]['changedPathsElided']);
        self::assertSame($decisions, $tight['decisions']);
        self::assertCount(24, $this->facts()['openTrials'][0]['changedPaths']);
    }

    public function testAnElisionMarkerCannotCostMoreThanThePathItReplaces(): void
    {
        $this->record('w1', 'test', ['a' => 'a']);
        $this->record('w2', 'make', [str_repeat('b', 100) => 'b']);
        $facts = $this->facts();
        $expected = $facts;
        $expected['openTrials'][1]['changedPaths'] = [];
        $expected['openTrials'][1]['changedPathsElided'] = 1;
        $bytes = \strlen(FactualSummarizer::encodeFacts($expected));

        self::assertSame($expected, FactualSummarizer::fitOperationalFacts($facts, $bytes));
    }

    public function testSuccessiveFitsKeepTheMostRecentlyUsedWorkspacesAndCountAllOmissions(): void
    {
        foreach (range(1, 6) as $i) {
            $this->record("w{$i}", 'make', []);
        }
        $this->record('w1', 'test', []);
        $full = $this->facts();
        $smaller = $full;
        foreach ([3, 2, 1] as $keep) {
            $expected = $full;
            $expected['openTrials'] = \array_slice($full['openTrials'], -$keep);
            $expected['openTrialsElided'] = 6 - $keep;
            $smaller = FactualSummarizer::fitOperationalFacts($smaller, \strlen(FactualSummarizer::encodeFacts($expected)));

            self::assertSame($expected, $smaller);
        }
        self::assertSame('w1', $smaller['openTrials'][0]['workspace']);
    }

    public function testTheLastIdentifierSurvivesExactlyWhileItFitsAlongsideDecisions(): void
    {
        $this->record('w1', 'make', ['first.php' => 'a']);
        $this->record('w2', 'test', ['second.php' => 'b']);
        $facts = $this->facts();
        $facts['decisions'] = [['question' => 'Proceed?', 'answer' => str_repeat('é', 300)]];
        $minimum = $facts;
        $minimum['openTrials'] = [['workspace' => 'w2']];
        $minimum['openTrialsElided'] = 1;
        $bytes = \strlen(FactualSummarizer::encodeFacts($minimum));
        $fitted = FactualSummarizer::fitOperationalFacts($facts, $bytes);
        self::assertSame($minimum, $fitted);

        unset($minimum['openTrials']);
        $minimum['openTrialsElided'] = 2;
        self::assertSame($minimum, FactualSummarizer::fitOperationalFacts($fitted, $bytes - 1));
        self::assertSame($minimum, FactualSummarizer::fitOperationalFacts($facts, 1));
    }

    public function testOversizedMetadataCannotProduceAPartialIdentifierOrAnUnboundedEntry(): void
    {
        $this->record(str_repeat('w', 2048), 'test', []);
        $this->record('w2', str_repeat('é', 1024), ['src/C.php' => 'digest']);
        $this->record('w3', 'make', [str_repeat('a', 2048) => 'a', 'src/Z.php' => 'z']);
        $facts = $this->facts();
        self::assertSame(1, $facts['openTrialsElided']);
        self::assertSame(['workspace' => 'w2'], $facts['openTrials'][0]);
        self::assertSame(['src/Z.php'], $facts['openTrials'][1]['changedPaths']);
        self::assertSame(1, $facts['openTrials'][1]['changedPathsElided']);
    }

    public function testReboundingAnUnknownTrialShapeDoesNotInventAWorkspace(): void
    {
        $facts = $this->facts();
        $facts['openTrials'] = [['changedPaths' => ['file.php']]];
        self::assertSame($facts, FactualSummarizer::fitOperationalFacts($facts, 1));

        $facts['openTrials'] = [['workspace' => 'w1']];
        $facts['openTrialsElided'] = 'unknown';
        self::assertSame($facts, FactualSummarizer::fitOperationalFacts($facts, 1));
    }

    /** @param array<int|string, mixed> $report */
    private function record(string $workspace, string $operation, array $report): int
    {
        $this->store->recordTrialRun('s', [
            'workspace' => $workspace, 'operation' => $operation, 'report' => $report,
        ]);

        return $this->events->nextSeq() - 1;
    }

    /** @return array<string, mixed> */
    private function facts(int $cut = 1): array
    {
        return $this->store->facts('s')->operationalFacts($cut);
    }

    private function compact(Compactor $compactor): Session
    {
        for ($i = 0; $i < 5; ++$i) {
            $this->store->recordTurn('s', 'user', "Continue {$i}");
        }
        self::assertNotNull($compactor->compactIfNeeded($this->store, $this->store->load('s')));

        return $this->store->load('s') ?? self::fail('The compacted session could not be replayed.');
    }

    /** @return array<string, mixed> */
    private function windowFacts(Session $session, ?int $context): array
    {
        $summary = $session->window($context)[0];
        self::assertSame('system', $summary['role']);
        $parts = explode(FactualSummarizer::FACTS_LABEL, $summary['content'], 2);
        self::assertCount(2, $parts);

        return json_decode($parts[1], true, 512, \JSON_THROW_ON_ERROR);
    }
}
