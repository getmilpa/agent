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
 * Validated governance, authorization-receipt, trial, compensation, and permission
 * event writer for {@see SessionStore}.
 */
final readonly class SessionGovernanceWriter
{
    public function __construct(private EventStoreInterface $events)
    {
    }

    /**
     * Append a signed ownership assertion after validating its required cryptographic shape.
     *
     * @param array<string, mixed> $assertion
     *
     * @throws \InvalidArgumentException
     */
    public function assertOwnership(string $id, array $assertion): void
    {
        foreach (['payload', 'signature', 'fingerprint'] as $field) {
            if (!\is_string($assertion[$field] ?? null) || $assertion[$field] === '') {
                throw new \InvalidArgumentException(sprintf(
                    'an ownership assertion without its "%s" is not an assertion: it must carry '
                    . 'non-empty string "payload", "signature" and "fingerprint" — nothing less '
                    . 'can be re-verified at consumption (greenhouse decisions/0056)',
                    $field,
                ));
            }
        }

        if (!\array_key_exists('uid', $assertion) || ($assertion['uid'] !== null && !\is_string($assertion['uid']))) {
            throw new \InvalidArgumentException(
                'an ownership assertion must declare its "uid" — the signer\'s self-declared name '
                . 'as a string, or null to say plainly that none was declared (greenhouse decisions/0056)',
            );
        }

        $this->append($id, SessionEvent::OwnershipAsserted, ['assertion' => $assertion]);
    }

    /**
     * Record a verified sequence-opening signature receipt and return its event seq.
     *
     * @param array<string, mixed> $receipt
     *
     * @throws \InvalidArgumentException
     */
    public function authorizeSequence(string $id, string $operation, array $receipt): int
    {
        if (trim($operation) === '') {
            throw new \InvalidArgumentException('a sequence receipt names the operation it was signed for (greenhouse decisions/0500)');
        }
        foreach (['payload', 'signature', 'fingerprint'] as $field) {
            if (!\is_string($receipt[$field] ?? null) || $receipt[$field] === '') {
                throw new \InvalidArgumentException(sprintf(
                    'a sequence receipt without its "%s" cannot be re-verified by whoever cites it: it must carry '
                    . 'non-empty string "payload", "signature" and "fingerprint" (greenhouse decisions/0500)',
                    $field,
                ));
            }
        }
        if (!\array_key_exists('uid', $receipt) || ($receipt['uid'] !== null && !\is_string($receipt['uid']))) {
            throw new \InvalidArgumentException(
                'a sequence receipt must declare its "uid" — a string, or null to say plainly none was declared',
            );
        }

        return $this->append($id, SessionEvent::SequenceAuthorized, [
            'operation' => $operation,
            'receipt' => [
                'payload' => $receipt['payload'],
                'signature' => $receipt['signature'],
                'fingerprint' => $receipt['fingerprint'],
                'uid' => $receipt['uid'],
            ],
        ]);
    }

    /** Record that an operation cited an existing sequence authorization receipt. */
    public function citeAuthorization(string $id, string $operation, string $receiptId): void
    {
        $this->append($id, SessionEvent::AuthorizationCited, ['operation' => $operation, 'receipt' => $receiptId]);
    }

    /** Release an active sequence authorization receipt. */
    public function releaseAuthorization(string $id, string $because): void
    {
        $this->append($id, SessionEvent::AuthorizationReleased, ['because' => $because]);
    }

    /**
     * Record a ceiling-lowering profile composition receipt.
     *
     * @param array{operation?: mixed, reductions?: mixed} $composition
     */
    public function recordCeilingComposition(string $id, array $composition): void
    {
        $operation = $composition['operation'] ?? null;
        $reductions = $composition['reductions'] ?? null;
        if (!\is_string($operation) || $operation === '' || !\is_array($reductions) || !array_is_list($reductions)) {
            throw new \InvalidArgumentException(
                'a ceiling composition must name its operation and carry a list of reductions; '
                . 'a receipt without them is a caller error, not a fact',
            );
        }
        if ($reductions === []) {
            throw new \InvalidArgumentException(
                'a composition that reduced nothing is not a fact worth recording — record only when a descent lowered the ceiling',
            );
        }

        $this->append($id, SessionEvent::CeilingComposed, ['composition' => $composition]);
    }

    /**
     * Record a host observer's witness independently of tool output and policy.
     *
     * @param array<string, mixed> $arguments
     */
    public function recordEffectObservation(string $id, string $tool, array $arguments, EffectObservation $observation): int
    {
        return $this->append($id, SessionEvent::EffectObserved, [
            'tool' => $tool,
            'argumentsDigest' => EffectObservation::argumentsDigest($arguments),
            'observation' => $observation->toArray(),
        ]);
    }

    /**
     * Record how an agent run terminated as a typed session fact.
     *
     * @param array<string, mixed> $termination
     */
    public function recordRunTermination(string $id, array $termination): void
    {
        if (!\is_string($termination['reason'] ?? null) || $termination['reason'] === '') {
            throw new \InvalidArgumentException('a run termination names its reason; without it it is not a fact');
        }

        $this->append($id, SessionEvent::RunTerminated, $termination);
    }

    /**
     * Record an isolated trial workspace run and its host-computed report.
     *
     * @param array<string, mixed> $run
     */
    public function recordTrialRun(string $id, array $run): void
    {
        if (!\is_string($run['workspace'] ?? null) || $run['workspace'] === '' || !\is_string($run['operation'] ?? null) || $run['operation'] === '') {
            throw new \InvalidArgumentException('a trial run names its workspace and its operation; without them it is not a fact');
        }
        if (!\is_array($run['report'] ?? null)) {
            throw new \InvalidArgumentException('a trial run carries its report — the diff the host computed — even when empty');
        }

        $this->append($id, SessionEvent::TrialRunRecorded, $run);
    }

    /**
     * Record promotion of trial workspace changes onto the host.
     *
     * @param array<string, mixed> $promotion
     */
    public function recordTrialPromotion(string $id, array $promotion): void
    {
        if (!\is_string($promotion['workspace'] ?? null) || $promotion['workspace'] === '' || !\is_array($promotion['paths'] ?? null)) {
            throw new \InvalidArgumentException('a promotion names its workspace and the paths it introduced');
        }

        $this->append($id, SessionEvent::TrialPromoted, $promotion);
    }

    /**
     * Record a compensation recipe citing the original call by sequence number.
     *
     * @param array<string, mixed> $compensation
     */
    public function recordCompensation(string $id, array $compensation): void
    {
        $of = $compensation['of'] ?? null;
        $operation = $compensation['operation'] ?? null;
        $seq = $compensation['call_seq'] ?? null;

        if (!\is_string($of) || $of === '' || !\is_string($operation) || $operation === '') {
            throw new \InvalidArgumentException(
                'a compensation names what ran and what undoes it: one without either is a recipe for nothing',
            );
        }
        if (!\is_int($seq) || $seq < 0) {
            throw new \InvalidArgumentException(
                'a compensation CITES the call whose arguments undo it («call_seq»): without the citation it '
                . 'is a name with no recipe, and copying the arguments here would be a second inventory of '
                . 'the same truth',
            );
        }

        $this->append($id, SessionEvent::CompensationRecorded, [
            'of' => $of,
            'operation' => $operation,
            'call_seq' => $seq,
        ]);
    }

    /**
     * Record disposal of a trial workspace.
     *
     * @param array<string, mixed> $discard
     */
    public function recordTrialDiscard(string $id, array $discard): void
    {
        if (!\is_string($discard['workspace'] ?? null) || $discard['workspace'] === '') {
            throw new \InvalidArgumentException('a discard names its workspace');
        }

        $this->append($id, SessionEvent::TrialDiscarded, $discard);
    }

    /** Remove a tool option from this session's table with a machine-readable code. */
    public function removeOption(string $id, string $option, string $code, ?string $message = null): void
    {
        $option = trim($option);
        $code = trim($code);
        if ($option === '' || $code === '') {
            return;
        }

        $this->append($id, SessionEvent::OptionRemoved, [
            'option' => $option,
            'reason' => ['code' => $code, 'message' => $message],
        ]);
    }

    /**
     * Declare prerequisite tools that must run before others in this session.
     *
     * @param list<string> $tools
     */
    public function requireFirst(string $id, array $tools): void
    {
        $names = array_map(static fn ($tool): string => trim($tool), $tools);
        $this->append($id, SessionEvent::PrerequisiteSet, [
            'tools' => array_values(array_diff($names, [''])),
        ]);
    }

    /**
     * Grant per-session permission for an operation, optionally narrowed by an envelope.
     *
     * @param array<string, mixed>|null $envelope
     * @param array<string, mixed>      $provenance
     */
    public function grant(string $id, string $operation, ?array $envelope = null, array $provenance = []): void
    {
        $payload = ['operation' => $operation];
        if ($envelope !== null) {
            $payload['envelope'] = $envelope;
            foreach (['base', 'requested', 'question', 'arguments_digest', 'by'] as $k) {
                if (\array_key_exists($k, $provenance)) {
                    $payload[$k] = $provenance[$k];
                }
            }
        }

        $this->append($id, SessionEvent::PermissionGranted, $payload);
    }

    /** Revoke a previously granted operation permission by appending a revocation event. */
    public function revoke(string $id, string $operation): void
    {
        $this->append($id, SessionEvent::PermissionRevoked, ['operation' => $operation]);
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function append(string $id, SessionEvent $type, array $payload): int
    {
        return SessionWriter::append($this->events, SessionStore::PREFIX . $id, $type, $payload);
    }
}
