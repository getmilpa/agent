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
 * Cheap, read-only answers to ordinary recovery questions over one session stream.
 *
 * Every answer cites the supporting stream event, and no result is cached or written anywhere.
 */
final readonly class SessionFacts
{
    /** Maximum raw result characters returned by an ordinary recovery query. */
    private const MAX_RESULT_CHARS = 4_000;

    /** Maximum result characters carried back into the model window by compaction. */
    private const MAX_COMPACTED_RESULT_CHARS = 600;

    /** Maximum characters returned for a verification's detail. */
    private const MAX_DETAIL_CHARS = 2_000;

    /** Explain recovery once per projection so repeated hints do not crowd out recorded facts. */
    private const RESULT_RECOVERY_POLICY = [
        'refetch' => 'new_read_not_recorded_result',
        'reinvoke' => 'not_result_recovery',
        'admission' => 'not_evaluated',
    ];

    /**
     * @param list<Event> $events the session's events in stream order
     */
    private function __construct(
        public string $session,
        private array $events,
    ) {
    }

    /** Build the query projection from one session stream and no other source. */
    public static function of(EventStoreInterface $events, string $session): self
    {
        return new self($session, $events->replay(SessionStore::PREFIX . $session));
    }

    /**
     * Build the query projection over an already-replayed stream.
     *
     * @param list<Event> $events the session's events in stream order
     */
    public static function fromEvents(string $session, array $events): self
    {
        return new self($session, $events);
    }

    /**
     * Structured facts at compaction time, derived from the same stream as every query.
     *
     * @return array<string, mixed>
     */
    public function operationalFacts(int $throughSeq): array
    {
        $asOfSeq = 0;
        foreach ($this->events as $event) {
            if ($event->type !== SessionEvent::Compacted->value) {
                $asOfSeq = max($asOfSeq, $event->seq);
            }
        }

        $calls = [];
        $hasTruncatedResult = false;
        $executions = [];
        $evidence = [];
        foreach ($this->events as $event) {
            if ($event->type === SessionEvent::ToolCalled->value) {
                $call = $this->operationalCall($event, $asOfSeq, $event->seq <= $throughSeq);
                $calls[] = $call;
                $hasTruncatedResult = $hasTruncatedResult || $call['resultTruncated'] === true;
            } elseif ($event->type === SessionEvent::OperationExecuted->value) {
                $executions[] = $this->executionFact($event, $asOfSeq, $event->seq <= $throughSeq);
            } elseif ($event->type === SessionEvent::EvidenceRecorded->value) {
                $evidence[] = $this->evidenceFact($event, $event->seq <= $throughSeq);
            }
        }

        return [
            'schema' => 'milpa.agent.operational-facts.v1',
            'session' => $this->session,
            'throughSeq' => $throughSeq,
            'asOfSeq' => $asOfSeq,
            'calls' => $calls,
            'executions' => $executions,
            'decisions' => $this->decisionsThrough($throughSeq),
            'evidence' => $evidence,
            'workState' => ArtifactWorkState::all($this->events),
            ...($hasTruncatedResult ? ['resultRecovery' => self::RESULT_RECOVERY_POLICY] : []),
            ...OpenTrialFacts::project($this->events, $throughSeq),
        ];
    }

    /**
     * Return the last recorded tool call whose structured target names the artifact.
     *
     * @return array<string, mixed>
     */
    public function lastCallForArtifact(string $artifact): array
    {
        $artifact = trim($artifact);
        if ($artifact === '') {
            return $this->notFound('name the artifact to recover its last call');
        }

        foreach ($this->recentCalls($artifact) as $event) {
            return $this->callAnswer($event, $artifact);
        }

        return $this->notFound(sprintf('no recorded call names artifact "%s"', $artifact));
    }

    /**
     * Return the last result of one operation, optionally narrowed to an artifact.
     *
     * @return array<string, mixed>
     */
    public function operationResult(string $operation, ?string $artifact = null): array
    {
        $operation = trim($operation);
        $artifact = $artifact === null ? null : trim($artifact);
        if ($operation === '') {
            return $this->notFound('name the operation whose result should be recovered');
        }
        if ($artifact === '') {
            return $this->notFound('an artifact filter cannot be empty');
        }

        foreach ($this->recentCalls($artifact, $operation) as $event) {
            return $this->callAnswer($event, $artifact);
        }

        $subject = $artifact === null ? $operation : sprintf('%s on "%s"', $operation, $artifact);

        return $this->notFound(sprintf('no recorded result for %s', $subject));
    }

    /**
     * Return the latest explicit verification verdict recorded for an artifact.
     *
     * @return array<string, mixed>
     */
    public function lastVerificationOf(string $artifact): array
    {
        $artifact = trim($artifact);
        if ($artifact === '') {
            return $this->notFound('name the artifact whose verification should be recovered');
        }

        foreach ($this->recentCalls($artifact) as $event) {
            $result = ArtifactIdentity::decodeResult($event->payload['result'] ?? '');
            $verification = $this->verificationDetails($event, $result);
            if ($verification === null) {
                continue;
            }

            return [
                'ok' => true,
                'session' => $this->session,
                'artifact' => $artifact,
                'verification' => [
                    'seq' => $event->seq,
                    'operation' => \is_string($event->payload['tool'] ?? null) ? $event->payload['tool'] : '?',
                    ...$verification,
                    'evidence' => ['event' => SessionEvent::ToolCalled->value, 'seq' => $event->seq],
                ],
            ];
        }

        return $this->notFound(sprintf('no explicit verification fact names artifact "%s"', $artifact));
    }

    /**
     * Return the last recorded call whose result declares a matching evidence receipt, or `ok:false`.
     *
     * @return array<string, mixed>
     */
    public function evidenceByPredicate(string $predicate, string $subject): array
    {
        $predicate = trim($predicate);
        $subject = trim($subject);
        if ($predicate === '' || $subject === '') {
            return $this->notFound('name the predicate and the subject whose evidence receipt should be recovered');
        }

        foreach ($this->recentCalls() as $event) {
            $payload = $event->payload;
            $decoded = ArtifactIdentity::decodeResult($payload['result'] ?? '');
            if (!\is_array($decoded) || !ArtifactIdentity::callSucceeded($payload, $decoded)) {
                continue;
            }
            $producer = \is_string($payload['tool'] ?? null) ? $payload['tool'] : '?';
            $receipt = EvidenceReceipt::fromEvidence($decoded['evidence'] ?? null, $producer);
            if ($receipt === null
                || $receipt->invalidates
                || !$receipt->speaksTo($predicate)
                || !$receipt->coversReference($subject)
            ) {
                continue;
            }

            $invalidator = $this->laterInvalidatorOf($event->seq, $predicate, $subject);

            return [
                'ok' => true,
                'session' => $this->session,
                'evidence' => [
                    'predicate' => $predicate,
                    'subject' => $receipt->subject,
                    'scope' => $receipt->scope,
                    'operation' => $producer,
                    'seq' => $event->seq,
                    'observedAtSeq' => $event->seq,
                    'fresh' => $invalidator === null,
                    'invalidatedAtSeq' => $invalidator['seq'] ?? null,
                    'invalidatedBy' => $invalidator['operation'] ?? null,
                    'servedAt' => $receipt->observation,
                    'evidence' => ['event' => SessionEvent::ToolCalled->value, 'seq' => $event->seq],
                ],
            ];
        }

        return $this->notFound(sprintf(
            'no recorded call declares evidence predicate "%s" for subject "%s"',
            $predicate,
            $subject,
        ));
    }

    /**
     * Return the last answered human decision and the two stream facts that evidence it.
     *
     * @return array<string, mixed>
     */
    public function lastDecision(): array
    {
        $decisions = $this->decisionsThrough(\PHP_INT_MAX);
        if ($decisions === []) {
            return $this->notFound('this session has no answered decision');
        }

        return [
            'ok' => true,
            'session' => $this->session,
            'decision' => $decisions[array_key_last($decisions)],
        ];
    }

    /**
     * The derived work state of every artifact this session touched, in first-touch order.
     *
     * @return array<string, mixed>
     */
    public function workState(): array
    {
        return [
            'ok' => true,
            'session' => $this->session,
            'artifacts' => ArtifactWorkState::all($this->events),
        ];
    }

    /**
     * The derived work state of one named artifact, or `ok:false` when nothing touched or planned it.
     *
     * @return array<string, mixed>
     */
    public function workStateFor(string $artifact): array
    {
        $artifact = trim($artifact);
        if ($artifact === '') {
            return $this->notFound('name the artifact whose work state should be derived');
        }

        $entry = ArtifactWorkState::forArtifact($this->events, $artifact);
        if ($entry === null) {
            return $this->notFound(sprintf('nothing touched or planned artifact "%s"', $artifact));
        }

        return [
            'ok' => true,
            'session' => $this->session,
            'artifact' => $artifact,
            'workState' => $entry,
        ];
    }

    /**
     * The weakest derived work state among the artifacts a todo's text names, or `null` when none match.
     *
     * @return array{state: string, artifact: string}|null
     */
    public function workStateForTodo(string $todoId): ?array
    {
        return ArtifactWorkState::forTodo($this->events, $todoId);
    }

    /**
     * @return array{seq: int, operation: string}|null
     */
    private function laterInvalidatorOf(int $receiptSeq, string $predicate, string $subject): ?array
    {
        foreach ($this->events as $event) {
            if ($event->seq <= $receiptSeq || $event->type !== SessionEvent::ToolCalled->value) {
                continue;
            }
            $payload = $event->payload;
            $decoded = ArtifactIdentity::decodeResult($payload['result'] ?? '');
            if (!\is_array($decoded)) {
                continue;
            }
            $receipt = EvidenceReceipt::fromEvidence($decoded['evidence'] ?? null);
            if ($receipt === null || !$receipt->speaksTo($predicate) || !$receipt->coversReference($subject)) {
                continue;
            }
            $succeeded = ArtifactIdentity::callSucceeded($payload, $decoded);
            if (($succeeded && $receipt->invalidates) || !$succeeded) {
                return [
                    'seq' => $event->seq,
                    'operation' => \is_string($payload['tool'] ?? null) ? $payload['tool'] : '?',
                ];
            }
        }

        return null;
    }

    /**
     * @param array<string, mixed> $payload
     *
     * @return array<string, array<string, mixed>>
     */
    private function resultRecovery(array $payload): array
    {
        $digest = 'sha256:' . hash('sha256', $this->canonicalJson($payload['arguments'] ?? null));
        if (($payload['mutating'] ?? null) !== false) {
            return ['recovery' => [
                'source' => 'recorded_call',
                'argumentsDigest' => $digest,
                'producer' => ($payload['mutating'] ?? null) === true ? 'mutating' : 'unknown',
            ]];
        }

        return ['refetch' => [
            'operation' => \is_string($payload['tool'] ?? null) ? $payload['tool'] : '?',
            'argumentsDigest' => $digest,
            'sameCallRecorded' => true,
        ]];
    }

    private function canonicalJson(mixed $value): string
    {
        $encoded = json_encode($this->sortedKeys($value), \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES);

        return \is_string($encoded) ? $encoded : '';
    }

    private function sortedKeys(mixed $value): mixed
    {
        if (!\is_array($value)) {
            return $value;
        }
        $sorted = [];
        foreach ($value as $key => $item) {
            $sorted[$key] = $this->sortedKeys($item);
        }
        if (!array_is_list($sorted)) {
            ksort($sorted);
        }

        return $sorted;
    }

    /** @return array<string, mixed> */
    private function operationalCall(Event $event, int $asOfSeq, bool $coveredByCompaction): array
    {
        $decoded = ArtifactIdentity::decodeResult($event->payload['result'] ?? '');
        $call = $this->callFields($event, $decoded, summary: true);
        $artifacts = array_values(array_unique(ArtifactIdentity::identities($event), \SORT_REGULAR));
        $call += [
            'artifacts' => $artifacts,
            'verification' => $this->verificationDetails($event, $decoded),
            'stillCurrent' => $artifacts === [] ? null : !$this->hasLaterCallForAny($event, $artifacts),
            'currentScope' => $artifacts === [] ? 'unknown' : 'latest_recorded_call',
            'currentAsOfSeq' => $asOfSeq,
            'coveredByCompaction' => $coveredByCompaction,
            'source' => ['event' => SessionEvent::ToolCalled->value, 'seq' => $event->seq],
        ];
        if ($call['resultTruncated'] === true) {
            $call += $this->resultRecovery($event->payload);
        }

        return $call;
    }

    /** @return array<string, mixed> */
    private function executionFact(Event $event, int $asOfSeq, bool $coveredByCompaction): array
    {
        $payload = $event->payload;

        return [
            'seq' => $event->seq,
            'operation' => \is_string($payload['operation'] ?? null) ? $payload['operation'] : '?',
            'argumentsDigest' => \is_string($payload['arguments_digest'] ?? null) ? $payload['arguments_digest'] : null,
            'executedBy' => \is_array($payload['executed_by'] ?? null) ? $payload['executed_by'] : null,
            'authorizedBy' => \is_array($payload['authorized_by'] ?? null) ? $payload['authorized_by'] : null,
            'stillCurrent' => null,
            'currentScope' => 'effect_currentness_not_declared',
            'currentAsOfSeq' => $asOfSeq,
            'coveredByCompaction' => $coveredByCompaction,
            'source' => ['event' => SessionEvent::OperationExecuted->value, 'seq' => $event->seq],
        ];
    }

    /** @return array<string, mixed> */
    private function evidenceFact(Event $event, bool $coveredByCompaction): array
    {
        $evidence = Evidence::fromArray($event->payload);

        return [
            ...$evidence->toArray(),
            'verifiable' => $evidence->isVerifiable(),
            'coveredByCompaction' => $coveredByCompaction,
            'source' => ['event' => SessionEvent::EvidenceRecorded->value, 'seq' => $event->seq],
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function decisionsThrough(int $throughSeq): array
    {
        $openQuestion = null;
        $decisions = [];
        foreach ($this->events as $event) {
            $type = SessionEvent::tryFrom($event->type);
            if ($type === SessionEvent::QuestionAsked) {
                $openQuestion = $event;

                continue;
            }
            if ($type === SessionEvent::AnswerWindowClosed) {
                $openQuestion = null;

                continue;
            }
            if ($type !== SessionEvent::QuestionAnswered) {
                continue;
            }

            $questionPayload = $openQuestion instanceof Event ? $openQuestion->payload : [];
            $answerId = \is_string($event->payload['id'] ?? null) ? $event->payload['id'] : '';
            $questionId = $openQuestion instanceof Event && \is_string($questionPayload['id'] ?? null)
                ? $questionPayload['id']
                : null;
            $rawWhy = \is_string($questionPayload['why'] ?? null) ? $questionPayload['why'] : null;
            $whyFields = $throughSeq === \PHP_INT_MAX
                ? ['why' => $rawWhy]
                : DecisionFacts::compactWhy($rawWhy);
            $decisions[] = [
                'id' => $answerId,
                'questionId' => $questionId,
                'idMatches' => $questionId === null ? null : $questionId === $answerId,
                'question' => $openQuestion instanceof Event
                    ? (\is_string($questionPayload['question'] ?? null) ? $questionPayload['question'] : '')
                    : null,
                'answer' => \is_string($event->payload['answer'] ?? null) ? $event->payload['answer'] : '',
                'reason' => \is_string($questionPayload['reason'] ?? null) ? $questionPayload['reason'] : null,
                ...$whyFields,
                'by' => \is_array($event->payload['by'] ?? null) ? $event->payload['by'] : null,
                'executor' => \is_string($event->payload['executor'] ?? null) ? $event->payload['executor'] : null,
                'evidence' => [
                    'question' => $openQuestion instanceof Event
                        ? ['event' => SessionEvent::QuestionAsked->value, 'seq' => $openQuestion->seq]
                        : null,
                    'answer' => ['event' => SessionEvent::QuestionAnswered->value, 'seq' => $event->seq],
                ],
            ];
            if ($throughSeq !== \PHP_INT_MAX) {
                $decisions[array_key_last($decisions)]['coveredByCompaction'] = $event->seq <= $throughSeq;
            }
            $openQuestion = null;
        }

        return $decisions;
    }

    /** @return \Generator<int, Event> */
    private function recentCalls(?string $artifact = null, ?string $operation = null): \Generator
    {
        for ($i = \count($this->events) - 1; $i >= 0; --$i) {
            $event = $this->events[$i];
            if ($event->type === SessionEvent::ToolCalled->value
                && ($operation === null || ($event->payload['tool'] ?? null) === $operation)
                && ($artifact === null || ArtifactIdentity::matches($event, $artifact))
            ) {
                yield $event;
            }
        }
    }

    /** @return array<string, mixed>|null */
    private function verificationDetails(Event $event, mixed $decoded): ?array
    {
        $declaration = ArtifactIdentity::verificationDeclaration($event, $decoded);
        if ($declaration === null) {
            return null;
        }
        $detail = $this->boundedValue($declaration['detail'], self::MAX_DETAIL_CHARS);

        return [
            'verified' => $declaration['verified'],
            'detail' => $detail['value'],
            'detailChars' => $detail['chars'],
            'detailTruncated' => $detail['truncated'],
        ];
    }

    /** @return array<string, mixed> */
    private function callFields(Event $event, mixed $decoded, bool $summary): array
    {
        $payload = $event->payload;

        return [
            'seq' => $event->seq,
            'operation' => \is_string($payload['tool'] ?? null) ? $payload['tool'] : '?',
            'target' => ArtifactIdentity::targetArguments($payload['arguments'] ?? null),
            'succeeded' => ArtifactIdentity::callSucceeded($payload, $decoded),
            'mutating' => ($payload['mutating'] ?? false) === true,
            'awaitingConfirmation' => \is_bool($payload['awaitingConfirmation'] ?? null)
                ? $payload['awaitingConfirmation']
                : null,
        ] + $this->resultProjection($event, $decoded, $summary);
    }

    /** @return array<string, mixed> */
    private function callAnswer(Event $event, ?string $artifact): array
    {
        $payload = $event->payload;
        $decoded = ArtifactIdentity::decodeResult($payload['result'] ?? '');
        $answer = [
            'ok' => true,
            'session' => $this->session,
            'call' => $this->callFields($event, $decoded, summary: false),
        ];
        if ($answer['call']['resultTruncated'] === true) {
            $answer['call'] += $this->resultRecovery($payload);
            $answer['resultRecovery'] = self::RESULT_RECOVERY_POLICY;
        }
        if ($artifact !== null) {
            $answer['artifact'] = $artifact;
        }

        return $answer;
    }

    /**
     * @param list<array{kind: string, value: string}> $artifacts
     */
    private function hasLaterCallForAny(Event $call, array $artifacts): bool
    {
        foreach ($this->events as $event) {
            if ($event->seq <= $call->seq || $event->type !== SessionEvent::ToolCalled->value) {
                continue;
            }
            foreach ($artifacts as $artifact) {
                if (ArtifactIdentity::matches($event, $artifact['value'])) {
                    return true;
                }
            }
        }

        return false;
    }

    /** @return array<string, mixed> */
    private function resultProjection(Event $event, mixed $decoded, bool $summary): array
    {
        [$valueKey, $returnedKey, $limit] = $summary
            ? ['resultSummary', 'resultSummaryChars', self::MAX_COMPACTED_RESULT_CHARS]
            : ['result', 'resultReturnedChars', self::MAX_RESULT_CHARS];
        $bounded = $this->boundedValue($event->payload['result'] ?? '', $limit);
        $declared = $event->payload['resultChars'] ?? null;
        $declared = \is_int($declared) ? $declared : null;
        $truncated = $declared === null ? null : $declared > $bounded['chars'];
        $returnedChars = $bounded['chars'];
        if ($bounded['truncated']) {
            $decoded = $bounded['value'];
            $returnedChars = mb_strlen($decoded);
            $truncated = true;
        }

        return [
            $valueKey => $decoded,
            'resultChars' => $declared,
            'resultStoredChars' => $bounded['chars'],
            $returnedKey => $returnedChars,
            'resultTruncated' => $truncated,
        ];
    }

    /**
     * @return array{value: string, chars: int, truncated: true}|array{value: mixed, chars: int, truncated: false}
     */
    private function boundedValue(mixed $value, int $limit): array
    {
        if (\is_string($value)) {
            $raw = $value;
        } else {
            $encoded = json_encode($value, \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES);
            $raw = \is_string($encoded) ? $encoded : '';
        }

        $chars = mb_strlen($raw);
        if ($chars <= $limit) {
            return ['value' => $value, 'chars' => $chars, 'truncated' => false];
        }

        return ['value' => mb_substr($raw, 0, $limit), 'chars' => $chars, 'truncated' => true];
    }

    /** @return array{ok: false, session: string, error: string} */
    private function notFound(string $error): array
    {
        return ['ok' => false, 'session' => $this->session, 'error' => $error];
    }
}
