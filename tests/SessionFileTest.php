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
use Milpa\Agent\SessionEvent;
use Milpa\Agent\SessionFile;
use Milpa\Agent\SessionStore;
use Milpa\EventStore\Event;
use Milpa\EventStore\EventStoreInterface;
use Milpa\EventStore\InMemoryEventStore;
use Milpa\EventStore\ProjectedReplayInterface;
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
