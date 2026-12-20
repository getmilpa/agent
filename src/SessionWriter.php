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
use Milpa\EventStore\EventStoreInterface;
use Milpa\EventStore\SequentialAppendInterface;

/**
 * Cite the event actually written. Only the store can allocate a global number
 * while excluding other writers. Older stores retain their original protocol.
 *
 * @internal
 */
final class SessionWriter
{
    /**
     * Append a session fact and return its position for later citations.
     *
     * @param array<string, mixed> $payload
     */
    public static function append(EventStoreInterface $events, string $streamId, SessionEvent $type, array $payload): int
    {
        if (interface_exists(SequentialAppendInterface::class) && $events instanceof SequentialAppendInterface) {
            return $events->appendNext($streamId, $type->value, $payload)->seq;
        }

        $event = new Event($streamId, $type->value, $payload, $events->nextSeq());
        $events->append($event);

        return $event->seq;
    }
}
