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
use Milpa\EventStore\FirstEventInterface;

/**
 * Read-side queries over a borrowed event store. Only the reducer needs the state inputs.
 * Opening, system and surface queries keep their own contracts for the underlying facts.
 *
 * @internal
 */
final readonly class SessionReads
{
    /** All queries share the caller's store, including its current stream and any broadcast bridge. */
    public function __construct(
        private EventStoreInterface $events,
        private SessionReducer $reducer = new SessionReducer(),
    ) {
    }

    /** Reduce one existing stream. An unknown id must remain distinguishable from an idle session. */
    public function load(string $id): ?Session
    {
        $events = $this->events->replay(SessionStore::PREFIX . $id);

        return $events === [] ? null : $this->reducer->reduce($id, $events);
    }

    /**
     * Reduce every session in one pass, preserving the order of first appearance.
     * A shared ledger can also contain streams belonging to other consumers.
     *
     * @return array<string, Session>
     */
    public function all(): array
    {
        $sessions = [];
        foreach ($this->events->replayAll() as $stream => $events) {
            if ($events !== [] && str_starts_with((string) $stream, SessionStore::PREFIX)) {
                $id = substr($stream, \strlen(SessionStore::PREFIX));
                $sessions[$id] = $this->reducer->reduce($id, $events);
            }
        }

        return $sessions;
    }

    /**
     * Enumerating sessions never needs to reduce the streams.
     *
     * @return list<string>
     */
    public function ids(): array
    {
        $ids = [];
        foreach ($this->events->streams() as $stream) {
            if (str_starts_with($stream, SessionStore::PREFIX)) {
                $ids[] = substr($stream, \strlen(SessionStore::PREFIX));
            }
        }

        return $ids;
    }

    /** Prefer the first matching row in append order when the store supports it. */
    public function opening(string $id): ?Event
    {
        $stream = SessionStore::PREFIX . $id;
        if ($this->events instanceof FirstEventInterface) {
            return $this->events->first($stream, SessionEvent::Started->value);
        }
        foreach ($this->events->replay($stream) as $event) {
            if ($event->type === SessionEvent::Started->value) {
                return $event;
            }
        }

        return null;
    }

    /** A missing ancestor or a loop in the lineage must never grant authority. */
    public function ceilingFor(string $id): ?AutonomyMode
    {
        $parent = $this->load($id)?->parentId;
        $seen = [$id => true];
        $ceiling = null;
        while ($parent !== null) {
            if (isset($seen[$parent])) {
                return AutonomyMode::Ask;
            }
            $seen[$parent] = true;
            $ancestor = $this->load($parent);
            if ($ancestor === null) {
                return AutonomyMode::Ask;
            }
            $ceiling = $ceiling?->strictest($ancestor->mode) ?? $ancestor->mode;
            $parent = $ancestor->parentId;
        }

        return $ceiling;
    }

    /**
     * The last well-formed system reference in this stream alone. Reusing one across sessions
     * would make a session depend on a second log for the system text used by its model.
     */
    public function systemRef(string $id): ?string
    {
        $ref = null;
        foreach ($this->events->replay(SessionStore::PREFIX . $id) as $event) {
            if ($event->type === SessionEvent::SystemSet->value && \is_string($event->payload['ref'] ?? null)) {
                $ref = $event->payload['ref'];
            }
        }

        return $ref;
    }
}
