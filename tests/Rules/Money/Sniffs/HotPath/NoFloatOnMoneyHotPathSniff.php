<?php

declare(strict_types=1);

namespace Money\Sniffs\HotPath;

use PHP_CodeSniffer\Files\File;
use PHP_CodeSniffer\Sniffs\Sniff;

/**
 * Forbids native `float` types in any signature (parameter type,
 * property type, return type) inside the bundle's hot-path
 * namespaces.
 *
 * The hot path covers:
 *  - `src/Money.php`
 *  - everything under `src/Currency/`
 *  - everything under `src/Decimal/`
 *
 * The bundle's monetary engine (DE-002, DE-004, ADR-0002, ADR-0004)
 * is drift-free by construction: every arithmetic and storage
 * representation is a string + integer. A `float` parameter or
 * return type in the hot path would re-introduce IEEE-754 binary
 * rounding the engine is meant to remove; the rule fails the build
 * the moment any caller signature drifts back to `float`.
 *
 * Test code, fixtures, and adapters outside the hot-path directories
 * are not in scope; the rule short-circuits on the file path.
 */
final class NoFloatOnMoneyHotPathSniff implements Sniff
{
    private const HOT_PATH_PATTERNS = [
        '#(^|/)src/Money\.php$#',
        '#(^|/)src/Currency/#',
        '#(^|/)src/Decimal/#',
    ];

    public function register(): array
    {
        return [
            \T_FUNCTION,
            \T_FN,
            \T_VARIABLE,
            \T_NULLABLE,
        ];
    }

    /**
     * @param int $stackPtr
     */
    public function process(File $phpcsFile, $stackPtr): void
    {
        $filename = $phpcsFile->getFilename();
        if (!$this->isHotPath($filename)) {
            return;
        }

        $tokens = $phpcsFile->getTokens();
        $token = $tokens[$stackPtr];

        switch ($token['code']) {
            case \T_FUNCTION:
            case \T_FN:
                $this->checkFunctionSignature($phpcsFile, $stackPtr);
                break;

            case \T_VARIABLE:
                $this->checkPropertyType($phpcsFile, $stackPtr);
                break;

            case \T_NULLABLE:
                $this->checkNullable($phpcsFile, $stackPtr);
                break;
        }
    }

    private function isHotPath(string $filename): bool
    {
        $normalized = str_replace('\\', '/', $filename);
        foreach (self::HOT_PATH_PATTERNS as $pattern) {
            if (preg_match($pattern, $normalized) === 1) {
                return true;
            }
        }

        return false;
    }

    private function checkFunctionSignature(File $phpcsFile, int $stackPtr): void
    {
        $tokens = $phpcsFile->getTokens();
        $token = $tokens[$stackPtr];

        $end = $token['code'] === T_FUNCTION ? ($token['parenthesis_closer'] ?? null) : $stackPtr;

        $close = $token['parenthesis_closer'] ?? null;
        if ($close !== null) {
            $this->checkTypeHintsInRange($phpcsFile, $stackPtr, $close);
        }

        if (isset($token['scope_opener'], $token['scope_closer'])) {
            $this->checkReturnType($phpcsFile, $token['scope_opener']);
        } else {
            $open = $tokens[$stackPtr]['parenthesis_opener'] ?? null;
            if ($open !== null) {
                $after = $phpcsFile->findNext(T_SEMICOLON, $open, $phpcsFile->numTokens);
                $this->checkReturnType($phpcsFile, $after !== false ? $after + 1 : $open);
            }
        }

        unset($end);
    }

    private function checkPropertyType(File $phpcsFile, int $stackPtr): void
    {
        $tokens = $phpcsFile->getTokens();

        $prev = $stackPtr - 1;
        while ($prev > 0 && in_array($tokens[$prev]['code'], [T_WHITESPACE, T_DOC_COMMENT, T_COMMENT], true)) {
            --$prev;
        }

        if ($prev <= 0) {
            return;
        }

        $modifierCodes = [T_PUBLIC, T_PROTECTED, T_PRIVATE, T_STATIC, T_VAR, T_READONLY];
        if (!in_array($tokens[$prev]['code'], $modifierCodes, true)) {
            return;
        }

        $typeStart = $stackPtr + 1;
        if (!isset($tokens[$typeStart])) {
            return;
        }

        if ($tokens[$typeStart]['code'] === T_COLON) {
            $this->scanForFloatInRange($phpcsFile, $stackPtr, $this->propertyEnd($phpcsFile, $stackPtr));

            return;
        }

        if (in_array($tokens[$typeStart]['code'], [T_NULLABLE, T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED], true)) {
            $this->scanForFloatInRange($phpcsFile, $stackPtr, $this->propertyEnd($phpcsFile, $stackPtr));
        }
    }

    private function propertyEnd(File $phpcsFile, int $stackPtr): int
    {
        $tokens = $phpcsFile->getTokens();
        $end = $stackPtr;
        $max = $phpcsFile->numTokens;
        while ($end < $max) {
            if (in_array($tokens[$end]['code'], [T_SEMICOLON, T_COMMA, T_OPEN_CURLY_BRACKET], true)) {
                return $end;
            }
            ++$end;
        }

        return $end;
    }

    private function checkNullable(File $phpcsFile, int $stackPtr): void
    {
        if (
            !$this->isInFunctionHeader($phpcsFile, $stackPtr)
            && !$this->isInPropertyHeader($phpcsFile, $stackPtr)
        ) {
            return;
        }

        $this->scanForFloatInRange($phpcsFile, $stackPtr, $this->contextEnd($phpcsFile, $stackPtr));
    }

    private function isInFunctionHeader(File $phpcsFile, int $stackPtr): bool
    {
        $tokens = $phpcsFile->getTokens();
        $max = $phpcsFile->numTokens;
        for ($i = $stackPtr - 1; $i >= 0 && $i < $max; --$i) {
            if (in_array($tokens[$i]['code'], [T_FUNCTION, T_FN], true)) {
                $open = $tokens[$i]['parenthesis_opener'] ?? null;

                return $open === null || $stackPtr <= $open;
            }
            if ($tokens[$i]['code'] === T_OPEN_CURLY_BRACKET) {
                return false;
            }
            if ($tokens[$i]['code'] === T_SEMICOLON) {
                return false;
            }
        }

        return false;
    }

    private function isInPropertyHeader(File $phpcsFile, int $stackPtr): bool
    {
        $tokens = $phpcsFile->getTokens();
        $max = $phpcsFile->numTokens;
        for ($i = $stackPtr - 1; $i >= 0 && $i < $max; --$i) {
            if (in_array($tokens[$i]['code'], [T_PUBLIC, T_PROTECTED, T_PRIVATE, T_VAR], true)) {
                return true;
            }
            if ($tokens[$i]['code'] === T_OPEN_CURLY_BRACKET) {
                return false;
            }
            if ($tokens[$i]['code'] === T_SEMICOLON) {
                return false;
            }
        }

        return false;
    }

    private function contextEnd(File $phpcsFile, int $stackPtr): int
    {
        $tokens = $phpcsFile->getTokens();
        $end = $stackPtr;
        $max = $phpcsFile->numTokens;
        $depth = 0;
        for ($i = $stackPtr; $i < $max; ++$i) {
            if ($tokens[$i]['code'] === T_OPEN_CURLY_BRACKET) {
                ++$depth;
                $end = $i;

                continue;
            }
            if ($tokens[$i]['code'] === T_CLOSE_CURLY_BRACKET) {
                if ($depth > 0) {
                    --$depth;
                }
                $end = $i;

                continue;
            }
            if ($depth === 0 && in_array($tokens[$i]['code'], [T_SEMICOLON, T_COMMA], true)) {
                $end = $i;

                break;
            }
        }

        return $end;
    }

    private function checkTypeHintsInRange(File $phpcsFile, int $from, int $to): void
    {
        $tokens = $phpcsFile->getTokens();
        for ($i = $from + 1; $i < $to; ++$i) {
            if ($tokens[$i]['code'] !== T_VARIABLE) {
                continue;
            }
            $typeStart = $i - 1;
            while (
                $typeStart > $from
                && in_array(
                    $tokens[$typeStart]['code'],
                    [T_NULLABLE, T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED, T_TYPE_UNION, T_TYPE_INTERSECTION, T_ELLIPSIS, T_WHITESPACE, T_BITWISE_AND, T_NS_SEPARATOR, T_COMMA],
                    true,
                )
            ) {
                --$typeStart;
            }
            $this->scanForFloatInRange($phpcsFile, $typeStart + 1, $i);
        }
    }

    private function checkReturnType(File $phpcsFile, int $stackPtr): void
    {
        $tokens = $phpcsFile->getTokens();
        $max = $phpcsFile->numTokens;
        for ($i = $stackPtr; $i < $max && $i < $stackPtr + 80; ++$i) {
            if ($tokens[$i]['code'] === T_COLON) {
                $this->scanForFloatInRange($phpcsFile, $i + 1, $this->returnTypeEnd($phpcsFile, $i + 1));

                return;
            }
            if ($tokens[$i]['code'] === T_OPEN_CURLY_BRACKET) {
                return;
            }
        }
    }

    private function returnTypeEnd(File $phpcsFile, int $from): int
    {
        $tokens = $phpcsFile->getTokens();
        $max = $phpcsFile->numTokens;
        for ($i = $from; $i < $max; ++$i) {
            if (
                in_array(
                    $tokens[$i]['code'],
                    [T_OPEN_CURLY_BRACKET, T_SEMICOLON, T_FN_ARROW, T_COLON],
                    true,
                )
            ) {
                return $i;
            }
        }

        return $max;
    }

    private function scanForFloatInRange(File $phpcsFile, int $from, int $to): void
    {
        $tokens = $phpcsFile->getTokens();
        $stringCodes = [T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED];
        for ($i = max(0, $from); $i < $to; ++$i) {
            if (!in_array($tokens[$i]['code'], $stringCodes, true)) {
                continue;
            }
            if (strtolower($tokens[$i]['content']) === 'float') {
                $phpcsFile->addError(
                    'Native float is forbidden in the monetary hot path; use string, int, Decimal, or Money.',
                    $i,
                    'FloatFound',
                );
            }
        }
    }
}
