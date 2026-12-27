<?php

/**
 * This file is part of milpa/forms — opt-in web form binding, CSRF, and localized validation over Operation schemas.
 *
 * (c) Rodrigo Vicente - TeamX Agency — https://teamx.agency <hola@teamx.agency>
 *
 * @license Apache-2.0
 *
 * @link    https://github.com/getmilpa/forms
 */

declare(strict_types=1);

namespace Milpa\Forms\Tests\Architecture;

use PHPUnit\Framework\TestCase;

/**
 * Structural complexity ratchet: no named method under `src/` may exceed
 * {@see self::MAX_COMPLEXITY} extended cyclomatic complexity.
 */
final class MethodComplexityRatchetTest extends TestCase
{
    public const int MAX_COMPLEXITY = 50;

    /** @var list<int> */
    private const array TRIVIA_TOKENS = [
        \T_WHITESPACE,
        \T_COMMENT,
        \T_DOC_COMMENT,
    ];

    /** @var list<int> */
    private const array DECISION_TOKENS = [
        \T_IF,
        \T_ELSEIF,
        \T_FOR,
        \T_FOREACH,
        \T_WHILE,
        \T_CASE,
        \T_CATCH,
        \T_BOOLEAN_AND,
        \T_BOOLEAN_OR,
        \T_LOGICAL_AND,
        \T_LOGICAL_OR,
        \T_COALESCE,
        \T_COALESCE_EQUAL,
    ];

    /** @var list<int|string> */
    private const array NON_TERNARY_PREVIOUS = [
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

    public function testNoSourceMethodExceedsTheComplexityCeiling(): void
    {
        $srcDir = \dirname(__DIR__, 2) . '/src';
        self::assertDirectoryExists($srcDir);

        $violations = self::findViolations($srcDir, self::MAX_COMPLEXITY);
        self::assertSame(
            [],
            $violations,
            'Methods exceeding ' . self::MAX_COMPLEXITY . " cyclomatic complexity:\n" . implode("\n", $violations),
        );
    }

    public function testRatchetAllowsBoundaryDetectsOverflowAndIgnoresNullableTypesInClosures(): void
    {
        $tmpDir = sys_get_temp_dir() . '/milpa-forms-cc-ratchet-' . bin2hex(random_bytes(6));
        $passDir = $tmpDir . '/pass';
        $failDir = $tmpDir . '/fail';
        mkdir($passDir, 0700, true);
        mkdir($failDir . '/Nested', 0700, true);
        try {
            $branches49 = str_repeat("        if (\$n > 0) {\n            \$n++;\n        }\n", 49);
            $atCeilingCode = "<?php\nfinal class AtCeiling\n{\n    public function exactlyFifty(int \$n): int\n    {\n"
                . "        \$fn = static fn (?string \$a, ?int \$b): ?string => \$a;\n"
                . $branches49
                . "        return \$n;\n    }\n}\n";
            file_put_contents($passDir . '/AtCeiling.php', $atCeilingCode);
            self::assertSame([], self::findViolations($passDir, self::MAX_COMPLEXITY));

            $branches50 = str_repeat("        if (\$n > 0) {\n            \$n++;\n        }\n", 50);
            file_put_contents($failDir . '/AtCeiling.php', $atCeilingCode);
            file_put_contents(
                $failDir . '/Nested/TooComplex.php',
                "<?php\nfinal class TooComplex\n{\n    public function fiftyOne(int \$n): int\n    {\n"
                . $branches50
                . "        return \$n;\n    }\n}\n",
            );
            $violations = self::findViolations($failDir, self::MAX_COMPLEXITY);
            self::assertCount(1, $violations);
            self::assertStringContainsString('Nested/TooComplex.php', $violations[0]);
            self::assertStringContainsString('fiftyOne', $violations[0]);
            self::assertStringContainsString('51 > 50', $violations[0]);
        } finally {
            @unlink($failDir . '/Nested/TooComplex.php');
            @rmdir($failDir . '/Nested');
            @unlink($failDir . '/AtCeiling.php');
            @rmdir($failDir);
            @unlink($passDir . '/AtCeiling.php');
            @rmdir($passDir);
            @rmdir($tmpDir);
        }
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

            $source = file_get_contents($file->getPathname());
            if ($source === false) {
                continue;
            }

            $relative = ltrim(substr($file->getPathname(), \strlen($directory)), '/');
            foreach (self::measureFile($source) as [$method, $complexity]) {
                if ($complexity > $ceiling) {
                    $violations[] = \sprintf('%s::%s() (complexity %d > %d)', $relative, $method, $complexity, $ceiling);
                }
            }
        }

        sort($violations);

        return $violations;
    }

    /**
     * @return list<array{0: string, 1: int}>
     */
    private static function measureFile(string $source): array
    {
        $tokens = token_get_all($source);
        $count = \count($tokens);
        $methods = [];

        for ($i = 0; $i < $count; $i++) {
            if (!\is_array($tokens[$i]) || $tokens[$i][0] !== \T_FUNCTION) {
                continue;
            }

            if (self::previousSignificantId($tokens, $i) === \T_USE) {
                continue;
            }

            $nameIndex = self::nextSignificantIndex($tokens, $i + 1, $count);
            if ($nameIndex < $count && $tokens[$nameIndex] === '&') {
                $nameIndex = self::nextSignificantIndex($tokens, $nameIndex + 1, $count);
            }
            if ($nameIndex >= $count || !\is_array($tokens[$nameIndex])) {
                continue;
            }

            $methodName = $tokens[$nameIndex][1];
            $openParen = self::nextSignificantIndex($tokens, $nameIndex + 1, $count);
            if ($openParen >= $count || $tokens[$openParen] !== '(') {
                continue;
            }

            $afterParams = self::skipBalancedParens($tokens, $openParen, $count);
            $bodyStart = self::findBodyOpenBrace($tokens, $afterParams, $count);
            if ($bodyStart === null) {
                continue;
            }

            [$complexity, $bodyEnd] = self::measureBody($tokens, $bodyStart, $count);
            $methods[] = [$methodName, $complexity];
            $i = $bodyEnd;
        }

        return $methods;
    }

    /**
     * @param list<array{0: int, 1: string, 2: int}|string> $tokens
     *
     * @return array{0: int, 1: int}
     */
    private static function measureBody(array $tokens, int $openBraceIndex, int $count): array
    {
        $complexity = 1;
        $braceDepth = 1;
        /** @var array<int, true> $matchOpenBraces */
        $matchOpenBraces = [];
        /** @var list<int> $matchDepths */
        $matchDepths = [];
        /** @var int|string $previousId */
        $previousId = '{';

        for ($k = $openBraceIndex + 1; $k < $count; $k++) {
            $token = $tokens[$k];
            if (\is_array($token) && \in_array($token[0], self::TRIVIA_TOKENS, true)) {
                continue;
            }

            $id = \is_array($token) ? $token[0] : $token;

            if ($id === \T_MATCH) {
                $matchBrace = self::findMatchBodyBrace($tokens, $k, $count);
                if ($matchBrace !== null) {
                    $matchOpenBraces[$matchBrace] = true;
                }
            }

            if ($id === '{' || $id === \T_CURLY_OPEN || $id === \T_DOLLAR_OPEN_CURLY_BRACES) {
                $braceDepth++;
                if ($id === '{' && isset($matchOpenBraces[$k])) {
                    $matchDepths[] = $braceDepth;
                }
            } elseif ($id === '}') {
                if ($matchDepths !== [] && end($matchDepths) === $braceDepth) {
                    array_pop($matchDepths);
                }
                $braceDepth--;
                if ($braceDepth === 0) {
                    return [$complexity, $k];
                }
            }

            if (\is_int($id) && \in_array($id, self::DECISION_TOKENS, true)) {
                $complexity++;
            } elseif ($id === '?' && !\in_array($previousId, self::NON_TERNARY_PREVIOUS, true)) {
                $complexity++;
            } elseif ($id === \T_DOUBLE_ARROW && $matchDepths !== [] && end($matchDepths) === $braceDepth) {
                $complexity++;
            }

            $previousId = $id;
        }

        return [$complexity, $count - 1];
    }

    /**
     * @param list<array{0: int, 1: string, 2: int}|string> $tokens
     */
    private static function previousSignificantId(array $tokens, int $index): int|string|null
    {
        for ($p = $index - 1; $p >= 0; $p--) {
            $token = $tokens[$p];
            if (\is_array($token) && \in_array($token[0], self::TRIVIA_TOKENS, true)) {
                continue;
            }

            return \is_array($token) ? $token[0] : $token;
        }

        return null;
    }

    /**
     * @param list<array{0: int, 1: string, 2: int}|string> $tokens
     */
    private static function nextSignificantIndex(array $tokens, int $start, int $count): int
    {
        for ($j = $start; $j < $count; $j++) {
            $token = $tokens[$j];
            if (\is_array($token) && \in_array($token[0], self::TRIVIA_TOKENS, true)) {
                continue;
            }

            return $j;
        }

        return $count;
    }

    /**
     * @param list<array{0: int, 1: string, 2: int}|string> $tokens
     */
    private static function skipBalancedParens(array $tokens, int $openParenIndex, int $count): int
    {
        $depth = 0;
        for ($j = $openParenIndex; $j < $count; $j++) {
            if ($tokens[$j] === '(') {
                $depth++;
            } elseif ($tokens[$j] === ')') {
                $depth--;
                if ($depth === 0) {
                    return $j + 1;
                }
            }
        }

        return $count;
    }

    /**
     * @param list<array{0: int, 1: string, 2: int}|string> $tokens
     */
    private static function findBodyOpenBrace(array $tokens, int $start, int $count): ?int
    {
        for ($j = $start; $j < $count; $j++) {
            if ($tokens[$j] === '{') {
                return $j;
            }
            if ($tokens[$j] === ';') {
                return null;
            }
        }

        return null;
    }

    /**
     * @param list<array{0: int, 1: string, 2: int}|string> $tokens
     */
    private static function findMatchBodyBrace(array $tokens, int $matchIndex, int $count): ?int
    {
        $openParen = self::nextSignificantIndex($tokens, $matchIndex + 1, $count);
        if ($openParen >= $count || $tokens[$openParen] !== '(') {
            return null;
        }

        $afterParens = self::skipBalancedParens($tokens, $openParen, $count);
        $openBrace = self::nextSignificantIndex($tokens, $afterParens, $count);

        return $openBrace < $count && $tokens[$openBrace] === '{' ? $openBrace : null;
    }
}
