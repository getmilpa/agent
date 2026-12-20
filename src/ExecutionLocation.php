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

/**
 * Validate the location and state recorded next to an operation execution.
 *
 * @internal
 */
final class ExecutionLocation
{
    private const KEYS = ['environment' => 1, 'confined' => 1, 'state' => 1, 'changed' => 1, 'pre_image' => 1];

    /**
     * Where an execution ran and what it left, as the fact carries it — nothing when nobody said.
     *
     * WHERE IT RAN IS PART OF THE FACT (greenhouse decisions/0588). «It executed» was true of a rehearsal in a
     * disposable copy and of an act in the house alike. An execution in the house says so, with the house's own
     * account of the state it touched: each path and its digest before and after — `null` for a path that was not
     * there. Equal digests are «it did not change», whatever the operation answered.
     *
     * The account is written by the house, so a malformed one is a defect, not an input: it is refused whole.
     *
     * @param array<string, mixed>|null $landed
     *
     * @return array{}|array{environment: string, confined: bool, state: list<array{path: string, before: ?string, after: ?string}>, changed: bool, pre_image: ?string}
     *
     * @throws \InvalidArgumentException when the account is not exactly the five facts of a receipt
     */
    public static function fields(?array $landed): array
    {
        if ($landed === null) {
            return [];
        }
        if (!self::valid($landed)) {
            throw new \InvalidArgumentException(
                'An execution says where it ran with exactly: environment, confined, state (a list of path, before, after), changed and pre_image.'
            );
        }

        /** @var array{environment: string, confined: bool, state: list<array{path: string, before: ?string, after: ?string}>, changed: bool, pre_image: ?string} $landed */
        return [
            'environment' => $landed['environment'],
            'confined' => $landed['confined'],
            'state' => $landed['state'],
            'changed' => $landed['changed'],
            'pre_image' => $landed['pre_image'],
        ];
    }

    /** @param array<string, mixed> $facts */
    private static function valid(array $facts): bool
    {
        return \count($facts) === \count(self::KEYS) && array_diff_key(self::KEYS, $facts) === []
            && \is_string($facts['environment']) && $facts['environment'] !== ''
            && \is_bool($facts['confined']) && \is_bool($facts['changed'])
            && self::optionalString($facts['pre_image']) && self::validState($facts['state']);
    }

    private static function validState(mixed $state): bool
    {
        return \is_array($state) && array_is_list($state)
            && array_filter($state, self::validEntry(...)) === $state;
    }

    private static function validEntry(mixed $entry): bool
    {
        return \is_array($entry) && array_keys($entry) === ['path', 'before', 'after']
            && \is_string($entry['path'])
            && self::optionalString($entry['before']) && self::optionalString($entry['after']);
    }

    private static function optionalString(mixed $value): bool
    {
        return $value === null || \is_string($value);
    }
}
