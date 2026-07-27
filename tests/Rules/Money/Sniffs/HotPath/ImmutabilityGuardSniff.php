<?php

declare(strict_types=1);

namespace Money\Sniffs\HotPath;

use PHP_CodeSniffer\Files\File;
use PHP_CodeSniffer\Sniffs\Sniff;

/**
 * Enforces the immutability contract on the bundle's value-object
 * trio:
 *  - `src/Money.php`
 *  - `src/Currency/Currency.php`
 *  - `src/Decimal/Decimal.php`
 *
 * For each declared class the sniff fails the build if any of:
 *  - the class is missing the `final` modifier;
 *  - the class is missing the `readonly` modifier;
 *  - the class declares a non-readonly property;
 *  - the class declares a public method whose name starts with `set`
 *    (a public setter is forbidden; a public fluent `with*()` is
 *    allowed by name and is enforced separately by the contract).
 *
 * The rule short-circuits on the file path; nothing outside the
 * three files is checked.
 *
 * Note: PHP supports `final readonly class` syntax; the sniff accepts
 * either token order.
 */
final class ImmutabilityGuardSniff implements Sniff
{
    private const GUARDED_FILES = [
        'src/Money.php',
        'src/Currency/Currency.php',
        'src/Decimal/Decimal.php',
    ];

    public function register(): array
    {
        return [
            T_CLASS,
        ];
    }

    /**
     * @param int $stackPtr
     */
    public function process(File $phpcsFile, $stackPtr): void
    {
        $filename = $phpcsFile->getFilename();
        if (!$this->isGuardedFile($filename)) {
            return;
        }

        $tokens = $phpcsFile->getTokens();
        $className = '';
        if (isset($tokens[$stackPtr + 2]) && $tokens[$stackPtr + 2]['code'] === T_STRING) {
            $className = $tokens[$stackPtr + 2]['content'];
        }

        $modifierStart = $stackPtr - 1;
        while (
            $modifierStart > 0
            && in_array($tokens[$modifierStart]['code'], [T_WHITESPACE, T_DOC_COMMENT, T_COMMENT], true)
        ) {
            --$modifierStart;
        }

        $hasFinal = false;
        $hasReadonly = false;
        $modifierCursor = $modifierStart;
        while (
            $modifierCursor > 0
            && in_array($tokens[$modifierCursor]['code'], [T_FINAL, T_READONLY, T_WHITESPACE], true)
        ) {
            if ($tokens[$modifierCursor]['code'] === T_FINAL) {
                $hasFinal = true;
            }
            if ($tokens[$modifierCursor]['code'] === T_READONLY) {
                $hasReadonly = true;
            }
            --$modifierCursor;
        }

        if (!$hasFinal) {
            $phpcsFile->addError(
                sprintf('Value object %s must be declared `final`.', $className !== '' ? $className : '<anonymous>'),
                $stackPtr,
                'MissingFinal',
            );
        }

        if (!$hasReadonly) {
            $phpcsFile->addError(
                sprintf('Value object %s must be declared `readonly`.', $className !== '' ? $className : '<anonymous>'),
                $stackPtr,
                'MissingReadonly',
            );
        }

        $scopeOpener = $tokens[$stackPtr]['scope_opener'] ?? null;
        $scopeCloser = $tokens[$stackPtr]['scope_closer'] ?? null;
        if ($scopeOpener === null || $scopeCloser === null) {
            return;
        }

        $this->checkProperties($phpcsFile, $scopeOpener, $scopeCloser);
        $this->checkPublicSetters($phpcsFile, $scopeOpener, $scopeCloser);
    }

    private function isGuardedFile(string $filename): bool
    {
        $normalized = str_replace('\\', '/', $filename);
        foreach (self::GUARDED_FILES as $needle) {
            if (preg_match('#(^|/)' . preg_quote($needle, '#') . '$#', $normalized) === 1) {
                return true;
            }
        }

        return false;
    }

    private function checkProperties(File $phpcsFile, int $scopeOpener, int $scopeCloser): void
    {
        $tokens = $phpcsFile->getTokens();
        for ($i = $scopeOpener + 1; $i < $scopeCloser; ++$i) {
            if ($tokens[$i]['code'] !== T_VARIABLE) {
                continue;
            }

            $prev = $i - 1;
            while (
                $prev > $scopeOpener
                && in_array($tokens[$prev]['code'], [T_WHITESPACE, T_DOC_COMMENT, T_COMMENT], true)
            ) {
                --$prev;
            }

            $modifierCodes = [T_PUBLIC, T_PROTECTED, T_PRIVATE, T_STATIC, T_VAR, T_READONLY];
            if (!in_array($tokens[$prev]['code'], $modifierCodes, true)) {
                continue;
            }

            if ($tokens[$prev]['code'] === T_READONLY) {
                continue;
            }

            $phpcsFile->addError(
                'Value-object property must be declared `readonly`; native float or mutable scalar properties drift the immutability contract.',
                $i,
                'NonReadonlyProperty',
            );
        }
    }

    private function checkPublicSetters(File $phpcsFile, int $scopeOpener, int $scopeCloser): void
    {
        $tokens = $phpcsFile->getTokens();
        for ($i = $scopeOpener + 1; $i < $scopeCloser; ++$i) {
            if ($tokens[$i]['code'] !== T_FUNCTION) {
                continue;
            }

            if ($this->isStaticMethod($phpcsFile, $i)) {
                continue;
            }

            $namePtr = $phpcsFile->findNext(T_STRING, $i + 1, $scopeCloser);
            if ($namePtr === false) {
                continue;
            }
            $name = strtolower($tokens[$namePtr]['content']);
            if (!str_starts_with($name, 'set')) {
                continue;
            }
            if (strlen($name) === 3) {
                continue;
            }

            $visibility = $this->resolveVisibility($phpcsFile, $i);
            if ($visibility !== 'public') {
                continue;
            }

            $phpcsFile->addError(
                sprintf(
                    'Public setter `%s()` is forbidden on a value object; use `with*()` for immutable updates or rename the method.',
                    $tokens[$namePtr]['content'],
                ),
                $namePtr,
                'PublicSetter',
            );
        }
    }

    private function isStaticMethod(File $phpcsFile, int $stackPtr): bool
    {
        $tokens = $phpcsFile->getTokens();
        for ($i = $stackPtr - 1; $i > 0; --$i) {
            $code = $tokens[$i]['code'];
            if ($code === T_STATIC) {
                return true;
            }
            if (in_array($code, [T_PUBLIC, T_PROTECTED, T_PRIVATE, T_FINAL, T_ABSTRACT, T_WHITESPACE, T_DOC_COMMENT, T_COMMENT, T_READONLY], true)) {
                continue;
            }

            return false;
        }

        return false;
    }

    private function resolveVisibility(File $phpcsFile, int $stackPtr): string
    {
        $tokens = $phpcsFile->getTokens();
        for ($i = $stackPtr - 1; $i > 0; --$i) {
            if (in_array($tokens[$i]['code'], [T_WHITESPACE, T_DOC_COMMENT, T_COMMENT, T_STATIC, T_FINAL, T_ABSTRACT, T_READONLY], true)) {
                continue;
            }
            if ($tokens[$i]['code'] === T_PUBLIC) {
                return 'public';
            }
            if ($tokens[$i]['code'] === T_PROTECTED) {
                return 'protected';
            }
            if ($tokens[$i]['code'] === T_PRIVATE) {
                return 'private';
            }

            break;
        }

        return 'public';
    }
}
