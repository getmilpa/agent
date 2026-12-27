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

namespace Milpa\Agent\Tests\Architecture;

use PHPUnit\Framework\TestCase;

/**
 * Structural complexity ratchet: no single named method under `src/` may exceed
 * {@see self::MAX_COMPLEXITY} extended cyclomatic complexity.
 */
final class MethodComplexityRatchetTest extends TestCase
{
    public const int MAX_COMPLEXITY = 50;

    /** @var array<int, true> */
    private const array DECISION_TOKENS = [
        \T_IF => true,
        \T_ELSEIF => true,
        \T_FOR => true,
        \T_FOREACH => true,
        \T_WHILE => true,
        \T_CASE => true,
        \T_CATCH => true,
        \T_BOOLEAN_AND => true,
        \T_BOOLEAN_OR => true,
        \T_LOGICAL_AND => true,
        \T_LOGICAL_OR => true,
        \T_COALESCE => true,
        \T_COALESCE_EQUAL => true,
    ];

    /** @var list<int|string> */
    private const array NON_TERNARY_QUESTION_PRECEDERS = [
        '(',
        ',',
        ':',
        \T_PUBLIC,
        \T_PROTECTED,
        \T_PRIVATE,
        \T_READONLY,
        \T_STATIC,
        \T_VAR,
        \T_CONST,
    ];

    /** @var list<int> */
    private const array TRIVIA_TOKENS = [
        \T_WHITESPACE,
        \T_COMMENT,
        \T_DOC_COMMENT,
    ];

    /** @var list<int> */
    private const array NON_EXPRESSION_MATCH_PRECEDERS = [
        \T_DOUBLE_COLON,
        \T_OBJECT_OPERATOR,
        \T_NULLSAFE_OBJECT_OPERATOR,
        \T_FUNCTION,
        \T_CONST,
    ];

    public function testNoSourceMethodExceedsTheComplexityCeiling(): void
    {
        $srcDir = \dirname(__DIR__, 2) . '/src';
        self::assertDirectoryExists($srcDir);

        $violations = self::findViolations($srcDir, self::MAX_COMPLEXITY);
        self::assertSame(
            [],
            $violations,
            'Methods exceeding ' . self::MAX_COMPLEXITY . " extended cyclomatic complexity:\n" . implode("\n", $violations),
        );
    }

    public function testSyntheticMethodAtExactCeilingPasses(): void
    {
        $branches = self::buildBranches(self::MAX_COMPLEXITY - 1);
        $source = "<?php\nfinal class AtCeiling\n{\n    public function atLimit(int \$x): int\n    {\n{$branches}        return \$x;\n    }\n}\n";

        self::withTempFixture('AtCeiling.php', $source, static function (string $tmpDir): void {
            self::assertSame([], self::findViolations($tmpDir, self::MAX_COMPLEXITY));
        });
    }

    public function testSyntheticMethodAboveCeilingFailsReportingFileMethodAndCounts(): void
    {
        $branches = self::buildBranches(self::MAX_COMPLEXITY);
        $source = "<?php\nfinal class OverCeiling\n{\n    public function overLimit(int \$x): int\n    {\n{$branches}        return \$x;\n    }\n}\n";

        self::withTempFixture('OverCeiling.php', $source, static function (string $tmpDir): void {
            $violations = self::findViolations($tmpDir, self::MAX_COMPLEXITY);
            self::assertCount(1, $violations);
            self::assertStringContainsString('OverCeiling.php', $violations[0]);
            self::assertStringContainsString('overLimit', $violations[0]);
            self::assertStringContainsString('51 > 50', $violations[0]);
        });
    }

    public function testNullableTypeInClosureDoesNotInflateComplexity(): void
    {
        $branches = self::buildBranches(self::MAX_COMPLEXITY - 1);
        $source = <<<PHP
<?php
final class NullableClosure
{
    public function withNullableClosure(int \$x): int
    {
        \$closure = static function (?string \$a, ?int \$b): ?string {
            return \$a;
        };
        \$arrow = static fn (?string \$c): ?int => null;
{$branches}        return \$x;
    }
}

PHP;

        self::withTempFixture('NullableClosure.php', $source, static function (string $tmpDir): void {
            self::assertSame([], self::findViolations($tmpDir, self::MAX_COMPLEXITY));
        });

        // Control: adding one real ternary `?` pushes the same method from 50 to 51 and fails.
        $withTernary = str_replace(
            '        return $x;',
            '        return $x > 0 ? $x : 0;',
            $source,
        );
        self::withTempFixture('NullableClosureWithTernary.php', $withTernary, static function (string $tmpDir): void {
            $violations = self::findViolations($tmpDir, self::MAX_COMPLEXITY);
            self::assertCount(1, $violations);
            self::assertStringContainsString('NullableClosureWithTernary.php', $violations[0]);
            self::assertStringContainsString('withNullableClosure', $violations[0]);
            self::assertStringContainsString('51 > 50', $violations[0]);
        });
    }

    /**
     * @return list<string>
     */
    private static function findViolations(string $directory, int $ceiling): array
    {
        $violations = [];
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS),
        );

        /** @var \SplFileInfo $file */
        foreach ($iterator as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }
            $relative = ltrim(substr($file->getPathname(), \strlen($directory)), '/');
            foreach (self::measureMethods($file->getPathname()) as $method) {
                if ($method['complexity'] > $ceiling) {
                    $violations[] = sprintf(
                        '%s::%s (%d > %d)',
                        $relative,
                        $method['name'],
                        $method['complexity'],
                        $ceiling,
                    );
                }
            }
        }

        sort($violations);

        return $violations;
    }

    /**
     * @return list<array{name: string, complexity: int}>
     */
    private static function measureMethods(string $filePath): array
    {
        $source = file_get_contents($filePath);
        if ($source === false) {
            return [];
        }

        $tokens = token_get_all($source);
        $count = \count($tokens);
        $methods = [];

        for ($i = 0; $i < $count; ++$i) {
            $token = $tokens[$i];
            if (!\is_array($token) || $token[0] !== \T_FUNCTION) {
                continue;
            }

            $nameIndex = self::skipTriviaAndReference($tokens, $i + 1, $count);
            if ($nameIndex >= $count || !\is_array($tokens[$nameIndex])) {
                continue;
            }

            $openParen = self::skipTrivia($tokens, $nameIndex + 1, $count);
            if ($openParen >= $count || $tokens[$openParen] !== '(') {
                continue;
            }

            $afterParams = self::skipBalancedParens($tokens, $openParen, $count);
            $bodyStart = self::findBodyOpenBrace($tokens, $afterParams, $count);
            if ($bodyStart === null) {
                continue;
            }

            [$complexity, $bodyEnd] = self::measureBodyComplexity($tokens, $bodyStart, $count);
            $methods[] = ['name' => $tokens[$nameIndex][1], 'complexity' => $complexity];
            $i = $bodyEnd;
        }

        return $methods;
    }

    /**
     * @param list<array{int, string, int}|string> $tokens
     *
     * @return array{0: int, 1: int}
     */
    private static function measureBodyComplexity(array $tokens, int $openBraceIndex, int $count): array
    {
        $complexity = 1;
        $braceDepth = 1;
        /** @var list<int> $matchBraceDepths */
        $matchBraceDepths = [];
        /** @var list<int|string> $matchStates */
        $matchStates = [];
        /** @var int|string $prevToken */
        $prevToken = '{';

        $k = $openBraceIndex + 1;
        while ($k < $count && $braceDepth > 0) {
            $token = $tokens[$k];
            $id = \is_array($token) ? $token[0] : $token;
            if (\is_int($id) && \in_array($id, self::TRIVIA_TOKENS, true)) {
                ++$k;

                continue;
            }

            $openedMatchBlock = self::advanceMatchState($matchStates, $id, $prevToken);

            if ($id === '{' || $id === \T_CURLY_OPEN || $id === \T_DOLLAR_OPEN_CURLY_BRACES) {
                ++$braceDepth;
                if ($openedMatchBlock) {
                    $matchBraceDepths[] = $braceDepth;
                }
            } elseif ($id === '}') {
                if ($matchBraceDepths !== [] && $matchBraceDepths[array_key_last($matchBraceDepths)] === $braceDepth) {
                    array_pop($matchBraceDepths);
                }
                --$braceDepth;
            } elseif (\is_int($id) && isset(self::DECISION_TOKENS[$id])) {
                ++$complexity;
            } elseif ($id === '?') {
                if (!\in_array($prevToken, self::NON_TERNARY_QUESTION_PRECEDERS, true)) {
                    ++$complexity;
                }
            } elseif (
                $id === \T_DOUBLE_ARROW
                && $matchBraceDepths !== []
                && $matchBraceDepths[array_key_last($matchBraceDepths)] === $braceDepth
            ) {
                ++$complexity;
            }

            $prevToken = $id;
            ++$k;
        }

        return [$complexity, $k - 1];
    }

    /**
     * Track `match (...) { ... }` headers, including nested match expressions inside match subjects.
     *
     * @param list<int|string> $matchStates
     * @param int|string       $id
     * @param int|string       $prevToken
     */
    private static function advanceMatchState(array &$matchStates, int|string $id, int|string $prevToken): bool
    {
        if ($matchStates !== []) {
            $topIndex = array_key_last($matchStates);
            $top = $matchStates[$topIndex];

            if ($top === 'expect_brace') {
                array_pop($matchStates);
                if ($id === '{') {
                    return true;
                }
            } elseif ($top === 'expect_paren') {
                if ($id === '(') {
                    $matchStates[$topIndex] = 1;

                    return false;
                }
                array_pop($matchStates);
            } elseif (\is_int($top)) {
                if ($id === '(') {
                    $matchStates[$topIndex] = $top + 1;
                } elseif ($id === ')') {
                    $matchStates[$topIndex] = $top === 1 ? 'expect_brace' : $top - 1;
                }
            }
        }

        if ($id === \T_MATCH && !\in_array($prevToken, self::NON_EXPRESSION_MATCH_PRECEDERS, true)) {
            $matchStates[] = 'expect_paren';
        }

        return false;
    }

    /**
     * @param list<array{int, string, int}|string> $tokens
     */
    private static function skipTrivia(array $tokens, int $index, int $count): int
    {
        while ($index < $count && \is_array($tokens[$index]) && \in_array($tokens[$index][0], self::TRIVIA_TOKENS, true)) {
            ++$index;
        }

        return $index;
    }

    /**
     * @param list<array{int, string, int}|string> $tokens
     */
    private static function skipTriviaAndReference(array $tokens, int $index, int $count): int
    {
        while ($index < $count) {
            $token = $tokens[$index];
            if ($token === '&' || (\is_array($token) && \in_array($token[0], self::TRIVIA_TOKENS, true))) {
                ++$index;

                continue;
            }

            break;
        }

        return $index;
    }

    /**
     * @param list<array{int, string, int}|string> $tokens
     */
    private static function skipBalancedParens(array $tokens, int $openParen, int $count): int
    {
        $depth = 0;
        for ($i = $openParen; $i < $count; ++$i) {
            if ($tokens[$i] === '(') {
                ++$depth;
            } elseif ($tokens[$i] === ')') {
                --$depth;
                if ($depth === 0) {
                    return $i + 1;
                }
            }
        }

        return $count;
    }

    /**
     * @param list<array{int, string, int}|string> $tokens
     */
    private static function findBodyOpenBrace(array $tokens, int $index, int $count): ?int
    {
        for ($i = $index; $i < $count; ++$i) {
            if ($tokens[$i] === '{') {
                return $i;
            }
            if ($tokens[$i] === ';') {
                return null;
            }
        }

        return null;
    }

    private static function buildBranches(int $count): string
    {
        $lines = '';
        for ($i = 1; $i <= $count; ++$i) {
            $lines .= "        if (\$x === {$i}) {\n            return {$i};\n        }\n";
        }

        return $lines;
    }

    /**
     * @param callable(string): void $assert
     */
    private static function withTempFixture(string $filename, string $source, callable $assert): void
    {
        $tmpDir = sys_get_temp_dir() . '/milpa-agent-cc-ratchet-' . bin2hex(random_bytes(6));
        mkdir($tmpDir, 0700, true);
        $path = $tmpDir . '/' . $filename;
        try {
            file_put_contents($path, $source);
            $assert($tmpDir);
        } finally {
            @unlink($path);
            @rmdir($tmpDir);
        }
    }
}
