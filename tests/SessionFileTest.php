<?php

/**
 * This file is part of the Milpa framework.
 *
 * (c) Rodrigo Vicente - TeamX Agency — https://teamx.agency <hola@teamx.agency>
 *
 * @license Apache-2.0
 *
 * @link    https://github.com/getmilpa/agent
 */

declare(strict_types=1);

namespace Milpa\Agent\Tests;

use Milpa\Agent\ModelCallIntake;
use Milpa\Agent\PendingQuestion;
use Milpa\Agent\ProgressReceipt;
use Milpa\Agent\SessionEvent;
use Milpa\Agent\SessionFile;
use Milpa\Agent\SessionStore;
use Milpa\EventStore\CorruptEventException;
use Milpa\EventStore\Event;
use Milpa\EventStore\EventStoreInterface;
use Milpa\EventStore\InMemoryEventStore;
use Milpa\EventStore\ProjectedReplayInterface;
use Milpa\EventStore\SequentialAppendInterface;
use PHPUnit\Framework\TestCase;

/** The optional reducer input must never escape through an audit or observation read. */
final class SessionFileTest extends TestCase
{
    private string $path;

    protected function setUp(): void
    {
        $this->path = sys_get_temp_dir() . '/session-file-' . bin2hex(random_bytes(8)) . '.jsonl';
    }

    protected function tearDown(): void
    {
        @unlink($this->path);
    }

    public function testAToolCallCitesTheNumberReturnedByTheWriter(): void
    {
        $stream = SessionStore::PREFIX . 's';
        if (interface_exists(SequentialAppendInterface::class)) {
            $events = $this->createMock(SequentialAppendInterface::class);
            $events->expects(self::never())->method('nextSeq');
            $events->expects(self::never())->method('append');
            $events->expects(self::once())->method('appendNext')
                ->with($stream, SessionEvent::ToolCalled->value, self::callback(static fn (array $p): bool => $p['tool'] === 'read'))
                ->willReturnCallback(static fn (string $id, string $type, array $payload): Event => new Event($id, $type, $payload, 87));
        } else {
            $events = new InMemoryEventStore();
            $events->append(new Event('other', 'import', [], 86));
        }

        self::assertSame(87, (new SessionStore($events))->recordToolCall('s', 'read', [], 'done'));
    }

    public function testAThirdPartyStoreKeepsItsOriginalTwoStepProtocol(): void
    {
        $events = $this->createMock(EventStoreInterface::class);
        $events->expects(self::once())->method('nextSeq')->willReturn(35);
        $events->expects(self::once())->method('append')->with(self::callback(
            static fn (Event $event): bool =>
            $event->seq === 35 && $event->streamId === SessionStore::PREFIX . 's'
            && $event->type === SessionEvent::ToolCalled->value && $event->payload['tool'] === 'read'
        ));

        self::assertSame(35, (new SessionStore($events))->recordToolCall('s', 'read', [], 'done'));
    }

    public function testAFailedAtomicWriteIsNeverRetriedWithASecondNumber(): void
    {
        $events = interface_exists(SequentialAppendInterface::class)
            ? $this->createMock(SequentialAppendInterface::class)
            : $this->createMock(EventStoreInterface::class);
        if ($events instanceof SequentialAppendInterface) {
            $events->expects(self::never())->method('append');
            $events->expects(self::never())->method('nextSeq');
            $events->expects(self::once())->method('appendNext')->willThrowException(new \RuntimeException('write failed'));
        } else {
            $events->expects(self::once())->method('nextSeq')->willReturn(1);
            $events->expects(self::once())->method('append')->willThrowException(new \RuntimeException('write failed'));
        }
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('write failed');
        (new SessionStore($events))->start('s', 'write');
    }

    public function testFileAndMemoryRecoverTheSameStateAndAllTheOriginalFacts(): void
    {
        $store = SessionFile::open($this->path);
        $writer = new SessionStore($store);
        $writer->start('a', 'prepare');
        $writer->start('b', 'check', parentId: 'a');
        $writer->recordTurn('a', 'user', 'first turn');
        $message = ['role' => 'user', 'content' => 'turn with π'];
        $window = [['class' => 'turn', ...$message]];
        $input = ModelCallIntake::fromChannelPayload('https://model.example/chat', [
            'system' => 'Use the ledger',
            'messages' => [$message],
            'tools' => [['name' => 'inspect']],
        ], window: $window);
        $writer->recordModelCall('a', $input);
        $writer->compact('a', 'summary', 3);
        $writer->recordModelCall('a', $input);
        $writer->recordTurn('a', 'assistant', 'done');
        $writer->ask('b', new PendingQuestion('q', 'Approve?', ['yes', 'no']));
        $store->append(new Event('unrelated', 'elsewhere', ['ok' => true], $store->nextSeq()));

        $memory = new InMemoryEventStore();
        foreach ($store->replayAll() as $events) {
            foreach ($events as $event) {
                $memory->append($event);
            }
        }
        $expected = new SessionStore($memory);
        $reader = new SessionStore(SessionFile::open($this->path));
        self::assertSame(['a', 'b'], $reader->ids());
        self::assertNull($reader->load('missing'));
        self::assertEquals($expected->loadAll(), $reader->loadAll());
        foreach (['a', 'b'] as $id) {
            self::assertEquals($expected->load($id), $reader->load($id));
            self::assertSame($expected->observation($id)->toArray(), $reader->observation($id)->toArray());
            self::assertEquals($expected->opening($id), $reader->opening($id));
            self::assertSame($expected->timeline($id), $reader->timeline($id));
            self::assertEquals($expected->stream($id), $reader->stream($id));
        }

        $events = $reader->stream('a');
        $calls = array_values(array_filter($events, static fn (Event $e): bool => $e->type === SessionEvent::ModelCalled->value));
        self::assertCount(1, array_filter($events, static fn (Event $e): bool => $e->type === SessionEvent::SystemSet->value));
        self::assertCount(2, $calls);
        self::assertSame($input->toPayload(), $calls[0]->payload);
        self::assertSame($window, $calls[1]->payload['window']);
        self::assertSame($input->systemRef(), $calls[1]->payload['system_ref']);
    }

    public function testWritingIsOptInAndSwitchingBackKeepsMixedSessionsReadable(): void
    {
        $ordinary = new SessionStore(SessionFile::open($this->path));
        $ordinary->start('s', 'check policy');
        $input = $this->input(1);
        $ordinary->recordModelCall('s', $input);
        $optedIn = new SessionStore(SessionFile::open($this->path, writeV2: true));
        $optedIn->recordModelCall('s', $input);
        $optedIn->recordModelCall('s', $input);
        $ordinary->recordModelCall('s', $input);
        $optedIn->recordModelCall('s', $input);

        $calls = $this->physicalCalls();
        self::assertSame([1, 2, 2, 1, 2], array_map(static fn (array $row): int => $row['v'] ?? 1, $calls));
        foreach ([0, 3] as $i) {
            self::assertArrayNotHasKey('v', $calls[$i]);
            self::assertArrayNotHasKey('codec', $calls[$i]);
        }
        foreach (['messages', 'window'] as $field) {
            self::assertSame('literal', $calls[1]['codec'][$field]['mode']);
            self::assertSame('delta', $calls[2]['codec'][$field]['mode']);
            self::assertNull($calls[2]['payload'][$field]);
            self::assertSame('literal', $calls[4]['codec'][$field]['mode']);
        }
        $fresh = new SessionStore(SessionFile::open($this->path));
        $logical = array_filter($fresh->stream('s'), static fn (Event $e): bool => $e->type === SessionEvent::ModelCalled->value);
        self::assertSame(array_fill(0, 5, $input->toPayload()), array_column($logical, 'payload'));
        self::assertSame($ordinary->observation('s')->toArray(), $fresh->observation('s')->toArray());
    }

    public function testCompactionAndProgressUseFullLogicalFactsWithoutConflatingWindowAndWire(): void
    {
        $writer = new SessionStore(SessionFile::open($this->path, writeV2: true));
        $writer->start('s', 'observe');
        $writer->recordTurn('s', 'user', 'first turn');
        $writer->recordModelCall('s', $this->input(1));
        $writer->compact('s', 'summary', 2);
        $writer->recordModelCall('s', $this->input(2));
        $writer->recordModelCall('s', $this->input(3, false));
        $writer->recordModelCall('s', $this->input(4));
        $writer->recordTurn('s', 'assistant', 'report');
        $calls = $this->physicalCalls();
        self::assertSame('delta', $calls[1]['codec']['window']['mode']);
        self::assertArrayNotHasKey('window', $calls[2]['payload']);
        self::assertArrayNotHasKey('window', $calls[2]['codec']);
        self::assertSame('delta', $calls[3]['codec']['messages']['mode']);
        self::assertSame('literal', $calls[3]['codec']['window']['mode']);
        $reader = new SessionStore(SessionFile::open($this->path));
        $projected = $reader->load('s');
        $memory = new InMemoryEventStore();
        $i = 0;
        foreach ($reader->stream('s') as $event) {
            if ($event->type === SessionEvent::ModelCalled->value) {
                ++$i;
                self::assertSame($this->input($i, $i !== 3)->toPayload(), $event->payload);
            }
            $memory->append($event);
        }
        self::assertSame(4, $i);
        $expected = new SessionStore($memory);
        self::assertEquals($expected->load('s'), $projected);
        self::assertSame($expected->observation('s')->toArray(), $reader->observation('s')->toArray());
        self::assertSame(
            ProgressReceipt::of($expected->stream('s'), 0, $memory->nextSeq() - 1)->toArray(),
            ProgressReceipt::of($reader->stream('s'), 0, $memory->nextSeq() - 1)->toArray(),
        );
    }

    public function testAnUndeclaredOrUnverifiedListCannotDisappearInAReducerProjection(): void
    {
        $writer = new SessionStore(SessionFile::open($this->path, writeV2: true));
        $writer->start('s', 'integrity');
        $writer->recordModelCall('s', $this->input(1));
        $lines = file($this->path);
        $i = array_key_last($lines);
        $row = json_decode($lines[$i], true, flags: JSON_THROW_ON_ERROR);
        unset($row['codec']['window']);
        $lines[$i] = json_encode($row, JSON_THROW_ON_ERROR) . "\n";
        file_put_contents($this->path, implode('', $lines));
        $this->expectException(CorruptEventException::class);
        (new SessionStore(SessionFile::open($this->path)))->load('s');
    }

    private function input(int $turn, bool $withWindow = true): ModelCallIntake
    {
        $last = ['role' => 'user', 'content' => 'turn ' . $turn];

        return ModelCallIntake::fromChannelPayload('https://model.example/chat', [
            'system' => 'Consistent instructions',
            'messages' => [['role' => 'assistant', 'content' => str_repeat('wire/', 900)], $last],
        ], window: $withWindow ? [
            ['class' => 'summary', 'role' => 'assistant', 'content' => str_repeat('logical π', 400)],
            ['class' => 'turn', ...$last],
        ] : null);
    }

    /** @return list<array<string, mixed>> */
    private function physicalCalls(): array
    {
        $calls = [];
        foreach (file($this->path) as $line) {
            $event = json_decode($line, true, flags: JSON_THROW_ON_ERROR);
            if ($event['type'] === SessionEvent::ModelCalled->value) {
                $calls[] = $event;
            }
        }

        return $calls;
    }

    public function testOnlyReducerReadsRequestTheOptionalProjection(): void
    {
        $id = SessionStore::PREFIX . 'a';
        $opened = new Event($id, SessionEvent::Started->value, ['goal' => 'keep'], 1);
        $call = new Event($id, SessionEvent::ModelCalled->value, ['messages' => [['role' => 'user']]], 2);
        $full = [$opened, $call];
        if (interface_exists(ProjectedReplayInterface::class)) {
            $events = $this->createMockForIntersectionOfInterfaces([EventStoreInterface::class, ProjectedReplayInterface::class]);
            $requests = [];
            $events->expects(self::exactly(2))->method('replayWithoutPayload')
                ->willReturnCallback(static function (string $type, ?string $stream) use (&$requests, $opened, $call, $id): array {
                    $requests[] = [$type, $stream];

                    return [$id => [$opened, new Event($id, $call->type, [], $call->seq, $call->recordedAt)]];
                });
            $events->expects(self::never())->method('replayAll');
            $events->expects(self::once())->method('replay')->with($id)->willReturn($full);
        } else {
            $events = $this->createMock(EventStoreInterface::class);
            $events->expects(self::once())->method('replayAll')->willReturn([$id => $full]);
            $events->expects(self::exactly(2))->method('replay')->with($id)->willReturn($full);
        }

        $store = new SessionStore($events);
        self::assertSame('keep', $store->load('a')?->goal);
        self::assertSame('keep', $store->loadAll()['a']->goal);
        self::assertSame($full, $store->stream('a'));
        if (isset($requests)) {
            self::assertSame([[SessionEvent::ModelCalled->value, $id], [SessionEvent::ModelCalled->value, null]], $requests);
        }
    }
}
