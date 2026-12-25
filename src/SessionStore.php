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

/**
 * Opens, appends to, and replays long-running agent sessions over an append-only event store.
 */
final readonly class SessionStore
{
    /** Stream prefix shared by every agent session event stream. */
    public const PREFIX = 'agent-session:';

    private SessionReads $reads;
    private SessionTodoWriter $todos;
    private SessionGovernanceWriter $governance;

    public function __construct(private EventStoreInterface $events)
    {
        $this->reads = new SessionReads($events);
        $this->todos = new SessionTodoWriter($events, $this->reads);
        $this->governance = new SessionGovernanceWriter($events);
    }

    /** Open a new session with its goal, autonomy mode, optional parent, and opening principal. */
    public function start(
        string $id,
        string $goal,
        AutonomyMode $mode = AutonomyMode::Ask,
        ?string $parentId = null,
        ?Principal $by = null,
    ): string {
        $this->append($id, SessionEvent::Started, [
            'goal' => $goal,
            'mode' => $mode->value,
            'parentId' => $parentId,
            'by' => $by?->toArray(),
        ]);

        return $id;
    }

    /** Most restrictive autonomy ceiling imposed by this session's ancestor chain, or null for roots. */
    public function ceilingFor(string $id): ?AutonomyMode
    {
        return $this->reads->ceilingFor($id);
    }

    /** Reconstruct a session by replaying its stream, or null if never opened. */
    public function load(string $id): ?Session
    {
        return $this->reads->load($id);
    }

    /**
     * Raw events of one session in order.
     *
     * @return list<Event>
     */
    public function stream(string $id): array
    {
        return $this->events->replay(self::PREFIX . $id);
    }

    /** Opening `session.started` event for this session, read without replaying the full stream when supported. */
    public function opening(string $id): ?Event
    {
        return $this->reads->opening($id);
    }

    /**
     * Every session known to this store, reconstructed in one replay pass.
     *
     * @return array<string, Session>
     */
    public function loadAll(): array
    {
        return $this->reads->all();
    }

    /**
     * Identifiers of all sessions known to this store.
     *
     * @return list<string>
     */
    public function ids(): array
    {
        return $this->reads->ids();
    }

    /** Append a conversation turn. */
    public function recordTurn(string $id, string $role, string $content): void
    {
        $this->append($id, SessionEvent::Turn, ['role' => $role, 'content' => $content]);
    }

    /**
     * Append a recorded tool call with its result and return its sequence number.
     *
     * @param array<string, mixed> $arguments
     */
    public function recordToolCall(
        string $id,
        string $tool,
        array $arguments,
        string $result,
        bool $ok = true,
        bool $mutating = false,
        ?int $resultChars = null,
        ?bool $awaitingConfirmation = null,
        ?int $effectObservationSeq = null,
    ): int {
        return $this->append($id, SessionEvent::ToolCalled, [
            'tool' => $tool,
            'arguments' => $arguments,
            'result' => $result,
            'resultChars' => $resultChars,
            'awaitingConfirmation' => $awaitingConfirmation,
            'ok' => $ok,
            'mutating' => $mutating,
            ...($effectObservationSeq === null ? [] : ['effectObservationSeq' => $effectObservationSeq]),
        ]);
    }

    /** Append an outgoing model call intake, writing `SystemSet` first whenever the system prompt changed. */
    public function recordModelCall(string $id, ModelCallIntake $intake): void
    {
        $ref = $intake->systemRef();
        if ($ref !== null && $this->reads->systemRef($id) !== $ref) {
            $this->append($id, SessionEvent::SystemSet, ['ref' => $ref, 'system' => $intake->system]);
        }

        $this->append($id, SessionEvent::ModelCalled, $intake->toPayload());
    }

    /**
     * Append normalized model usage and answering-model metadata returned by the provider.
     *
     * @param array<string, mixed> $return
     */
    public function recordModelReturn(string $id, array $return): void
    {
        $this->append($id, SessionEvent::ModelReturned, $return);
    }

    /** Append verbatim provider reasoning output for one model call. */
    public function recordModelReasoning(string $id, string $reasoning): void
    {
        $this->append($id, SessionEvent::ModelReasoned, ['reasoning' => $reasoning]);
    }

    /**
     * Append the materialisation receipt of an executed operation with observed actor/executor metadata.
     *
     * @param ?array{principal: ?string, provenance: string, session: ?string} $authorizedBy
     * @param array<string, mixed>|null                                        $landed
     */
    public function recordExecution(
        string $id,
        string $operation,
        ?Principal $executedBy,
        string $executorSource,
        ?array $authorizedBy,
        string $argumentsDigest,
        ?array $landed = null,
    ): void {
        $this->append($id, SessionEvent::OperationExecuted, ExecutionLocation::fields($landed) + [
            'operation' => $operation,
            'executed_by' => [
                'principal' => $executedBy?->id,
                'source' => $executorSource,
                'verified' => $executedBy !== null && $executedBy->verified,
            ],
            'authorized_by' => $authorizedBy,
            'arguments_digest' => $argumentsDigest,
        ]);
    }

    /** Deliver an informational message into a recipient session's stream. */
    public function message(string $to, string $from, string $content): void
    {
        $this->append($to, SessionEvent::MessageSent, ['from' => $from, 'content' => $content]);
    }

    /** Append a window-compaction summary through `$throughSeq` without deleting any history. */
    public function compact(string $id, string $summary, int $throughSeq): void
    {
        $this->append($id, SessionEvent::Compacted, ['summary' => $summary, 'through' => $throughSeq]);
    }

    /** Set or supersede the session's working plan. */
    public function setPlan(string $id, string $plan): void
    {
        $this->todos->setPlan($id, $plan);
    }

    /** Create or move a non-done todo; refuses bare transitions into `done`. */
    public function setTodo(string $id, Todo $todo): void
    {
        $this->todos->setTodo($id, $todo);
    }

    /** Record one verifiable piece of evidence into the session ledger. */
    public function recordEvidence(string $id, Evidence $evidence): void
    {
        $this->todos->recordEvidence($id, $evidence);
    }

    /** Close an existing todo after recording verifiable evidence tied to it. */
    public function completeTodo(string $id, string $todoId, Evidence $evidence): void
    {
        $this->todos->completeTodo($id, $todoId, $evidence);
    }

    /**
     * Return verifiable evidence tied to one todo.
     *
     * @return list<Evidence>
     */
    public function evidenceFor(string $id, string $todoId): array
    {
        return $this->todos->evidenceFor($id, $todoId);
    }

    /** Pause the session on a pending question awaiting an answer. */
    public function ask(string $id, PendingQuestion $question): void
    {
        $this->append($id, SessionEvent::QuestionAsked, $question->toArray());
    }

    /** Close an expired question window and end the session if its deadline has passed. */
    public function expireIfDue(string $id, \DateTimeImmutable $now): bool
    {
        $sesion = $this->load($id);
        if ($sesion?->question === null || !$sesion->question->hasExpired($now)) {
            return false;
        }

        $cuando = $now->format(\DateTimeInterface::ATOM);
        $this->append($id, SessionEvent::AnswerWindowClosed, [
            'id' => $sesion->question->id,
            'at' => $cuando,
        ]);
        $this->end($id, sprintf(
            'the window to answer «%2$s» closed at %1$s, and nobody answered',
            $cuando,
            $sesion->question->question,
        ));

        return true;
    }

    /** Record the answer to an open question and unblock the session. */
    public function answer(
        string $id,
        string $questionId,
        string $answer,
        ?Principal $by = null,
        ?string $executor = null,
    ): void {
        $this->append($id, SessionEvent::QuestionAnswered, [
            'id' => $questionId,
            'answer' => $answer,
            'by' => $by?->toArray(),
            'executor' => $executor,
        ]);
    }

    /** Record that a governed sequence paused mid-run awaiting consent. */
    public function recordSequencePaused(string $id, PausedSequence $paused): void
    {
        $this->append($id, SessionEvent::SequencePaused, $paused->toArray());
    }

    /** Record that a paused governed sequence resumed after consent arrived. */
    public function recordSequenceResumed(string $id, string $sequenceId): void
    {
        $this->append($id, SessionEvent::SequenceResumed, ['sequenceId' => $sequenceId]);
    }

    /**
     * Append a signed claim of ownership over this session.
     *
     * @param array<string, mixed> $assertion
     *
     * @throws \InvalidArgumentException
     */
    public function assertOwnership(string $id, array $assertion): void
    {
        $this->governance->assertOwnership($id, $assertion);
    }

    /**
     * Store the verified signature receipt opening a governed sequence.
     *
     * @param array<string, mixed> $receipt
     *
     * @throws \InvalidArgumentException
     */
    public function authorizeSequence(string $id, string $operation, array $receipt): int
    {
        return $this->governance->authorizeSequence($id, $operation, $receipt);
    }

    /** Record that a call cited an active sequence authorization receipt. */
    public function citeAuthorization(string $id, string $operation, string $receiptId): void
    {
        $this->governance->citeAuthorization($id, $operation, $receiptId);
    }

    /** Release an active sequence authorization receipt. */
    public function releaseAuthorization(string $id, string $because): void
    {
        $this->governance->releaseAuthorization($id, $because);
    }

    /**
     * Record a ceiling-lowering profile composition receipt.
     *
     * @param array{operation?: mixed, reductions?: mixed} $composition
     */
    public function recordCeilingComposition(string $id, array $composition): void
    {
        $this->governance->recordCeilingComposition($id, $composition);
    }

    /**
     * Record a host observer's witness independently of tool output and policy.
     *
     * @param array<string, mixed> $arguments
     */
    public function recordEffectObservation(string $id, string $tool, array $arguments, EffectObservation $observation): int
    {
        return $this->governance->recordEffectObservation($id, $tool, $arguments, $observation);
    }

    /**
     * Record how one agent run ended as a typed session fact.
     *
     * @param array<string, mixed> $termination
     */
    public function recordRunTermination(string $id, array $termination): void
    {
        $this->governance->recordRunTermination($id, $termination);
    }

    /**
     * Record an isolated trial workspace run and its host-computed diff report.
     *
     * @param array<string, mixed> $run
     */
    public function recordTrialRun(string $id, array $run): void
    {
        $this->governance->recordTrialRun($id, $run);
    }

    /**
     * Record promotion of trial workspace changes onto the host.
     *
     * @param array<string, mixed> $promotion
     */
    public function recordTrialPromotion(string $id, array $promotion): void
    {
        $this->governance->recordTrialPromotion($id, $promotion);
    }

    /**
     * Record a compensation recipe citing the original call by sequence number.
     *
     * @param array<string, mixed> $compensation
     */
    public function recordCompensation(string $id, array $compensation): void
    {
        $this->governance->recordCompensation($id, $compensation);
    }

    /**
     * Record disposal of a trial workspace.
     *
     * @param array<string, mixed> $discard
     */
    public function recordTrialDiscard(string $id, array $discard): void
    {
        $this->governance->recordTrialDiscard($id, $discard);
    }

    /** Remove an option from this session's tool table with a machine-readable reason code. */
    public function removeOption(string $id, string $option, string $code, ?string $message = null): void
    {
        $this->governance->removeOption($id, $option, $code, $message);
    }

    /**
     * Declare prerequisite tools that must run before others in this session.
     *
     * @param list<string> $tools
     */
    public function requireFirst(string $id, array $tools): void
    {
        $this->governance->requireFirst($id, $tools);
    }

    /**
     * Grant per-session permission for an operation, optionally bounded by an effect envelope.
     *
     * @param array<string, mixed>|null $envelope
     * @param array<string, mixed>      $provenance
     */
    public function grant(string $id, string $operation, ?array $envelope = null, array $provenance = []): void
    {
        $this->governance->grant($id, $operation, $envelope, $provenance);
    }

    /** Revoke a previously granted operation permission. */
    public function revoke(string $id, string $operation): void
    {
        $this->governance->revoke($id, $operation);
    }

    /** Change this session's autonomy mode mid-session. */
    public function setMode(string $id, AutonomyMode $mode): void
    {
        $this->append($id, SessionEvent::ModeChanged, ['mode' => $mode->value]);
    }

    /** Update or clear this session's standing goal. */
    public function setGoal(string $id, string $goal): void
    {
        $this->append($id, SessionEvent::GoalChanged, ['goal' => trim($goal)]);
    }

    /** End the session with its reason, recording any open todos first. */
    public function end(string $id, string $because): void
    {
        $abiertas = $this->todos->openWorkEntries($id);
        if ($abiertas !== []) {
            $this->append($id, SessionEvent::EndedWithOpenWork, ['todos' => $abiertas]);
        }

        $this->append($id, SessionEvent::Ended, ['because' => $because]);
    }

    /** Build narrow recovery queries over this session's stream. */
    public function facts(string $id): SessionFacts
    {
        return SessionFacts::of($this->events, $id);
    }

    /** Build the full channel observation over this session's stream. */
    public function observation(string $id): SessionObservation
    {
        return SessionObservation::of($this->events, $id);
    }

    /**
     * Project session events strictly after `$since` through the canonical projector.
     *
     * @return list<array<string, mixed>>
     */
    public function timeline(string $id, int $since = 0): array
    {
        $events = array_filter($this->stream($id), static fn (Event $event): bool => $event->seq > $since);

        return (new SessionProjector())->projectAll(array_values($events));
    }

    /**
     * Return todos still in non-terminal state (including `blocked`).
     *
     * @return list<Todo>
     */
    public function openTodos(string $id): array
    {
        return $this->todos->openTodos($id);
    }

    /** Transfer all open todos from one session to another while preserving lineage. */
    public function transferOpenTodos(string $from, string $to): int
    {
        return $this->todos->transferOpenTodos($from, $to);
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function append(string $id, SessionEvent $type, array $payload): int
    {
        return SessionWriter::append($this->events, self::PREFIX . $id, $type, $payload);
    }
}
