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

use Milpa\EventStore\EventStoreInterface;

/**
 * Plan, todo, evidence, and open-work inheritance writer for {@see SessionStore}.
 *
 * Enforces that every write into `done` travels through {@see self::completeTodo()} with
 * verifiable {@see Evidence}, while preserving versioned lineage and open-work snapshots.
 */
final readonly class SessionTodoWriter
{
    public function __construct(
        private EventStoreInterface $events,
        private SessionReads $reads,
    ) {
    }

    /** Record a new or repeated plan version with supersession lineage. */
    public function setPlan(string $id, string $plan): void
    {
        $anterior = $this->reads->load($id);
        $version = $anterior instanceof Session ? $anterior->planVersion : 0;
        $cambio = ($anterior instanceof Session ? $anterior->plan : null) !== $plan;

        $this->append($id, SessionEvent::PlanSet, [
            'plan' => $plan,
            'version' => $cambio ? $version + 1 : $version,
            'supersedes' => $cambio && $version > 0 ? $version : null,
        ]);
    }

    /** Create or move a non-done todo; refuses bare transitions into `done`. */
    public function setTodo(string $id, Todo $todo): void
    {
        if ($todo->status === TodoStatus::Done) {
            throw new \LogicException(
                'a done without evidence does not exist: the transition to `done` is not this '
                . 'door\'s to write. Claim it via completeTodo() with the Evidence that backs it, '
                . 'and the house will judge whether the evidence covers the claim (greenhouse '
                . 'decisions/0183).',
            );
        }

        $this->writeTodo($id, $todo);
    }

    /** Append one verifiable piece of evidence to the session ledger. */
    public function recordEvidence(string $id, Evidence $evidence): void
    {
        if (!$evidence->isVerifiable()) {
            throw new \InvalidArgumentException(
                'evidence must point at something a reader can re-check: a non-empty reference — a '
                . 'path, an operation, a test. Evidence that cannot be re-checked is a claim, and the '
                . 'ledger records evidence, not claims (D2).',
            );
        }

        $this->append($id, SessionEvent::EvidenceRecorded, $evidence->toArray());
    }

    /** Close an existing todo atomically after recording verifiable evidence tied to it. */
    public function completeTodo(string $id, string $todoId, Evidence $evidence): void
    {
        if (!$evidence->isVerifiable()) {
            throw new \InvalidArgumentException(
                'a todo cannot be closed on evidence that points at nothing: the evidence needs a '
                . 'non-empty reference a reader can re-check (D2).',
            );
        }

        $tarjeta = self::findTodo($this->reads->load($id), $todoId);
        if ($tarjeta === null) {
            throw new \InvalidArgumentException(sprintf(
                'cannot close todo "%s": it is not a todo of this session. Evidence closes a todo '
                . 'that exists, never one conjured at completion time (D2).',
                $todoId,
            ));
        }

        $this->recordEvidence($id, $evidence->forTodo($todoId));
        $this->writeTodo($id, $tarjeta->withStatus(TodoStatus::Done));
    }

    /**
     * Return verifiable evidence tied to one todo.
     *
     * @return list<Evidence>
     */
    public function evidenceFor(string $id, string $todoId): array
    {
        return $this->reads->load($id)?->evidenceFor($todoId) ?? [];
    }

    /**
     * Return todos still in non-terminal state (including `blocked`).
     *
     * @return list<Todo>
     */
    public function openTodos(string $id): array
    {
        return $this->reads->load($id)?->pendingTodos() ?? [];
    }

    /** Transfer all open todos from one session to another while preserving lineage. */
    public function transferOpenTodos(string $from, string $to): int
    {
        $abiertas = $this->openTodos($from);
        if ($abiertas === []) {
            return 0;
        }

        $ids = [];
        foreach ($abiertas as $todo) {
            $ids[] = ['id' => $todo->id, 'version' => $todo->version];
            $this->append($to, SessionEvent::TodoChanged, [
                ...$todo->toArray(),
                'version' => 1,
                'supersedes' => null,
                'from' => null,
                'origin' => $todo->origin?->value,
                'inheritedFrom' => ['session' => $from, 'version' => $todo->version],
            ]);
        }

        $this->append($from, SessionEvent::TodosTransferred, ['to' => $to, 'todos' => $ids]);

        return \count($abiertas);
    }

    /**
     * Build the open-work snapshot entries appended before a session ends.
     *
     * @return list<array<string, mixed>>
     */
    public function openWorkEntries(string $id): array
    {
        $sesion = $this->reads->load($id);
        $abiertas = [];
        foreach ($sesion?->pendingTodos() ?? [] as $todo) {
            $abiertas[] = [
                'id' => $todo->id,
                'status' => $todo->status->value,
                'version' => $todo->version,
                'disposition' => TodoDisposition::Open->value,
                'mutationsSince' => max(0, $sesion->mutations - $todo->mutationsAt),
            ];
        }

        return $abiertas;
    }

    private static function findTodo(?Session $session, string $id): ?Todo
    {
        foreach ($session->todos ?? [] as $todo) {
            if ($todo->id === $id) {
                return $todo;
            }
        }

        return null;
    }

    private function writeTodo(string $id, Todo $todo): void
    {
        $session = $this->reads->load($id);
        $previo = self::findTodo($session, $todo->id);

        $cambio = $previo === null
            || $previo->status !== $todo->status
            || $previo->text !== $todo->text;
        $version = $previo === null ? 1 : ($cambio ? $previo->version + 1 : $previo->version);

        $this->append($id, SessionEvent::TodoChanged, [
            ...$todo->toArray(),
            'version' => $version,
            'mutationsAt' => $session->mutations ?? 0,
            'origin' => $previo === null
                ? TodoOrigin::derive($todo->status, $session->toolCalls ?? 0)->value
                : null,
            'planVersion' => $session->planVersion ?? 0,
            'bornInPlan' => $previo === null ? ($session->planVersion ?? 0) : $previo->bornInPlan,
            'supersedes' => $cambio && $previo !== null ? $previo->version : null,
            'from' => $cambio && $previo !== null ? $previo->status->value : null,
            'evidenced' => $todo->status === TodoStatus::Done
                ? ($session instanceof Session && $session->evidenceFor($todo->id) !== [])
                : null,
        ]);
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function append(string $id, SessionEvent $type, array $payload): int
    {
        return SessionWriter::append($this->events, SessionStore::PREFIX . $id, $type, $payload);
    }
}
