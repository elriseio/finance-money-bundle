<?php

declare(strict_types=1);

namespace Elrise\Finance\Bundle\Money\Itests\Fixtures;

use Elrise\Finance\Bundle\Money\Currency\Currency;
use Elrise\Finance\Bundle\Money\Money;

/**
 * Minimal `FundConverter` stub for the `fund_converter` scenario
 * (DE-011). The full `FundConverter` lands in Wave 2 (ADR-0005)
 * with the external-multiplier logic; for the Wave 7 load-test
 * slice we only need the round-trip helpers, so this stub exposes
 * `toCanonical` (Money -> canonical string) and `fromCanonical`
 * (canonical string + target currency -> Money) as a thin
 * pass-through.
 *
 * Replacing this stub with the real Wave 2 FundConverter is a
 * drop-in change: the signatures and the round-trip semantics are
 * preserved, so the scenario and its contract tests do not need
 * to be updated.
 */
final class FundConverter
{
    /**
     * Serialise a Money to its canonical decimal string at the
     * currency's authoritative scale.
     */
    public static function toCanonical(Money $money): string
    {
        return $money->canonicalString();
    }

    /**
     * Parse a canonical decimal string back into a Money at the
     * supplied currency's scale. The string's own scale is
     * informational only; the currency scale always wins.
     */
    public static function fromCanonical(string $canonical, Currency $currency): Money
    {
        return Money::fromCanonicalString($canonical, $currency);
    }

    private function __construct()
    {
    }
}
