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

/**
 * Stateless rules for extracting, normalising, and matching artifact identities,
 * decoding recorded tool results, and reading producer-declared verification verdicts
 * from `session.tool_called` events.
 */
final class ArtifactIdentity
{
    /** Argument names that identify or locate a target without returning source bodies or edit payloads. */
    private const TARGET_ARGUMENTS = [
        'plugin',
        'artifact',
        'class',
        'name',
        'target',
        'path',
        'file',
    ];

    /**
     * Extract target-identifying string arguments from a tool call payload.
     *
     * @return array<string, string>
     */
    public static function targetArguments(mixed $arguments): array
    {
        if (!\is_array($arguments)) {
            return [];
        }

        $target = [];
        foreach (self::TARGET_ARGUMENTS as $key) {
            if (\is_string($arguments[$key] ?? null) && trim($arguments[$key]) !== '') {
                $target[$key] = $arguments[$key];
            }
        }

        return $target;
    }

    /**
     * Identities declared in documented devtools target/result positions — never arbitrary nested metadata.
     *
     * @return list<array{kind: string, value: string}>
     */
    public static function identities(Event $event): array
    {
        $tool = \is_string($event->payload['tool'] ?? null) ? $event->payload['tool'] : '';
        $arguments = \is_array($event->payload['arguments'] ?? null) ? $event->payload['arguments'] : [];
        $result = self::decodeResult($event->payload['result'] ?? '');
        $identities = [];

        [$argument, $fields] = match ($tool) {
            'implement', 'edit' => ['class', ['class' => 'class', 'file' => 'path']],
            'validate' => ['target', ['target' => 'target', 'manifest' => 'path']],
            'make' => ['name', []],
            'artifact_contract', 'artifact:contract', 'artifact.contract' => [
                'name', ['class' => 'class', 'name' => 'name', 'file' => 'path', 'path' => 'path'],
            ],
            default => [null, []],
        };
        if ($argument !== null) {
            self::addIdentity($identities, $argument, $arguments[$argument] ?? null);
        }
        if (\is_array($result)) {
            foreach ($fields as $field => $kind) {
                self::addIdentity($identities, $kind, $result[$field] ?? null);
            }
            if ($tool === 'make' && \is_array($result['files'] ?? null)) {
                foreach ($result['files'] as $file) {
                    if (\is_array($file)) {
                        self::addIdentity($identities, 'path', $file['path'] ?? null);
                    }
                }
            }
        }

        return $identities;
    }

    /** Whether a tool call event names the queried artifact spelling. */
    public static function matches(Event $event, string $artifact): bool
    {
        foreach (self::identities($event) as $identity) {
            if (self::valuesNameSame($identity['value'], $artifact)) {
                return true;
            }
        }

        return false;
    }

    /** Whether one identity value and one queried spelling name the same artifact. */
    public static function valuesNameSame(string $candidate, string $artifact): bool
    {
        if (self::isQualified($artifact)) {
            return self::isQualified($candidate) && self::sameQualified($candidate, $artifact);
        }

        return self::normalise($candidate) === self::normalise($artifact)
            || self::leaf($candidate) === self::leaf($artifact);
    }

    /**
     * Whether two identity sets refer to the same artifact.
     *
     * @param list<array{kind: string, value: string}> $a
     * @param list<array{kind: string, value: string}> $b
     */
    public static function identitiesOverlap(array $a, array $b): bool
    {
        foreach ($a as $mine) {
            foreach ($b as $theirs) {
                if (self::valuesNameSame($mine['value'], $theirs['value'])) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Whether free text (such as a todo description) mentions any of an artifact's identities.
     *
     * @param list<array{kind: string, value: string}> $identities
     */
    public static function textNamesAny(string $text, array $identities): bool
    {
        if (trim($text) === '') {
            return false;
        }
        foreach ($identities as $identity) {
            $value = $identity['value'];
            if ($value !== '' && str_contains($text, $value)) {
                return true;
            }
            $leaf = self::leaf($value);
            if ($leaf !== ''
                && preg_match('/(?<![A-Za-z0-9_])' . preg_quote($leaf, '/') . '(?![A-Za-z0-9_])/u', $text) === 1
            ) {
                return true;
            }
        }

        return false;
    }

    /** Decode a JSON string result when valid JSON, otherwise return the raw value unchanged. */
    public static function decodeResult(mixed $result): mixed
    {
        if (!\is_string($result)) {
            return $result;
        }

        $decoded = json_decode($result, true);

        return json_last_error() === \JSON_ERROR_NONE ? $decoded : $result;
    }

    /**
     * Whether a recorded tool call succeeded at both the call wrapper and decoded result levels.
     *
     * @param array<string, mixed> $payload
     */
    public static function callSucceeded(array $payload, mixed $decoded): bool
    {
        $succeeded = ($payload['ok'] ?? true) === true;
        if (\is_array($decoded) && \is_bool($decoded['ok'] ?? null)) {
            $succeeded = $succeeded && $decoded['ok'];
        }

        return $succeeded;
    }

    /**
     * Read only explicit verification verdict shapes declared by devtools operations.
     *
     * @return array{verified: bool, detail: mixed}|null
     */
    public static function verificationDeclaration(Event $event, mixed $result): ?array
    {
        if (!\is_array($result)) {
            return null;
        }

        $tool = \is_string($event->payload['tool'] ?? null) ? $event->payload['tool'] : '';
        $callOk = ($event->payload['ok'] ?? true) === true;

        if ($tool === 'implement' || $tool === 'edit') {
            if (($result['ok'] ?? null) !== true || !\is_string($result['verified'] ?? null) || trim($result['verified']) === '') {
                return null;
            }

            return ['verified' => $callOk, 'detail' => $result['verified']];
        }

        if ($tool === 'make') {
            if (!\is_bool($result['ok'] ?? null)
                || !\is_array($result['verify'] ?? null)
                || !\is_bool($result['verify']['ok'] ?? null)
            ) {
                return null;
            }

            return [
                'verified' => $callOk && $result['ok'] && $result['verify']['ok'],
                'detail' => $result['verify'],
            ];
        }

        if ($tool === 'validate') {
            if (!\is_bool($result['ok'] ?? null) || !\is_array($result['checks'] ?? null)) {
                return null;
            }

            return ['verified' => $callOk && $result['ok'], 'detail' => $result['checks']];
        }

        return null;
    }

    /**
     * @param list<array{kind: string, value: string}> $identities
     */
    private static function addIdentity(array &$identities, string $kind, mixed $value): void
    {
        if (\is_string($value) && trim($value) !== '') {
            $identities[] = ['kind' => $kind, 'value' => $value];
        }
    }

    private static function sameQualified(string $candidate, string $artifact): bool
    {
        $candidate = self::normalise($candidate);
        $artifact = self::normalise($artifact);

        return $candidate === $artifact
            || str_ends_with($candidate, '/' . $artifact)
            || str_ends_with($artifact, '/' . $candidate);
    }

    private static function isQualified(string $artifact): bool
    {
        return str_contains($artifact, '/') || str_contains($artifact, '\\');
    }

    private static function leaf(string $artifact): string
    {
        $parts = explode('/', self::normalise($artifact));
        $leaf = $parts[array_key_last($parts)] ?? '';

        return str_ends_with($leaf, '.php') ? substr($leaf, 0, -4) : $leaf;
    }

    private static function normalise(string $artifact): string
    {
        return trim(str_replace('\\', '/', trim($artifact)), '/');
    }
}
