<?php

declare(strict_types=1);

namespace Elrise\Finance\Bundle\Money\Itests\Contract;

/**
 * Single source of truth for the no-raw-money regex used by
 * the load-test envelope guard (DE-012) and the scenario smoke
 * checks (DE-010, DE-011).
 *
 * The pattern matches any digit-decimal-number sequence that is
 * not preceded by an alphanumeric character. This is the
 * conservative form: hex strings (`0xC0FFEE`), run ids
 * (`0123456789abcdef`), and 16-char hex dumps never match the
 * pattern, but raw money amounts (`100.50`, `1.5`, `0.01`) do.
 *
 * The regex is exposed as both a public constant and a static
 * helper method so both the smoke script and the PHP guard can
 * use the same source of truth — inlining the regex in two
 * places would let the two implementations drift apart and
 * silently accept or reject different envelopes.
 */
final class NoAmountRegex
{
    public const PATTERN = '/(?<![A-Za-z0-9])[0-9]+\.[0-9]+/';

    /**
     * Field names allowed to carry values that match the pattern.
     * The list intentionally covers both the camelCase
     * (`seedHex`) and snake_case (`seed_hex`) spellings because
     * the envelope top-level uses snake_case (`run_id`) while the
     * historical scenario metric payload used snake_case
     * (`seed_hex`); both are non-amount hex strings and must
     * survive the guard.
     *
     * @var list<string>
     */
    public const ALLOWED_FIELDS = [
        'run_id',
        'seedHex',
        'seed_hex',
    ];

    private function __construct()
    {
    }

    public static function matches(string $value): bool
    {
        return preg_match(self::PATTERN, $value) === 1;
    }
}
