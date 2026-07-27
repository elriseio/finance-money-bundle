<?php

declare(strict_types=1);

namespace Elrise\Finance\Bundle\Money\Itests\Fixtures;

use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * Deterministic operand, currency, and multiplier factories for the
 * integration load-testing scenarios (DE-010..DE-013).
 *
 * Every public method is static and accepts an optional
 * {@see Mt19937} engine so that scenarios can reproduce the exact
 * sequence across `composer install --no-interaction` runs. The
 * default seed is the canonical project anchor `0xC0FFEE`; scenarios
 * that want a different seed pass their own engine clone.
 *
 * The class is intentionally dependency-free with respect to the
 * bundle's runtime (`Money`, `Currency`, etc.). Scenarios compose
 * the produced strings / integers with the bundle's real
 * constructors; the fixtures themselves stay cheap to load in
 * unit tests.
 */
final class Operands
{
    public const DEFAULT_SEED = 0xC0FFEE;

    private const MULTIPLIERS = [
        1,
        10,
        100,
        1_000,
        10_000,
        100_000,
        1_000_000,
        100_000_000,
    ];

    private function __construct()
    {
    }

    /**
     * Return a deterministic decimal string of the requested scale,
     * uniformly distributed in `[0, maxMinorUnits]` expressed in
     * `10^-scale` fractional units.
     *
     * The fractional part is padded with leading zeros up to `$scale`
     * digits so the canonical string length is preserved across calls
     * with the same seed and scale.
     *
     * @param int         $scale          non-negative scale (number of fractional digits); default 2
     * @param int         $maxMinorUnits  upper bound expressed as a whole-number of currency minor units
     * @param Mt19937|null $engine         optional seed; default seed is {@see self::DEFAULT_SEED}
     */
    public static function randomAmount(int $scale = 2, int $maxMinorUnits = 1_000_000_000, ?Mt19937 $engine = null): string
    {
        self::assertScale($scale);

        $engine ??= new Mt19937(self::DEFAULT_SEED);
        $randomizer = new Randomizer($engine);

        $scalePow = bcpow('10', (string) $scale, 0);
        $upperBound = (int) bcmul((string) $maxMinorUnits, $scalePow, 0);

        if ($upperBound < 0) {
            throw new \InvalidArgumentException(sprintf('Computed upper bound overflows PHP int (scale=%d, maxMinorUnits=%d).', $scale, $maxMinorUnits));
        }

        $value = (string) $randomizer->getInt(0, $upperBound);

        $integerPart = bcdiv($value, $scalePow, 0);

        if ($scale === 0) {
            return $integerPart;
        }

        $fractionalPart = bcmod($value, $scalePow);
        $fractionalPart = str_pad($fractionalPart, $scale, '0', STR_PAD_LEFT);

        return $integerPart . '.' . $fractionalPart;
    }

    /**
     * Pick a currency code uniformly from the supplied allow list.
     *
     * Each integration scenario builds its own multi-currency allow
     * list inline via `CurrencyRegistry::fromCatalogue(...)`. This
     * helper picks uniformly from the caller-supplied allow list.
     *
     * @param list<string> $allowList non-empty list of three-letter ISO codes
     * @param Mt19937|null $engine    optional seed; default seed is {@see self::DEFAULT_SEED}
     */
    public static function randomCurrencyCode(array $allowList, ?Mt19937 $engine = null): string
    {
        if ($allowList === []) {
            throw new \InvalidArgumentException('Allow list must contain at least one currency code.');
        }

        $engine ??= new Mt19937(self::DEFAULT_SEED);
        $randomizer = new Randomizer($engine);

        $index = $randomizer->getInt(0, count($allowList) - 1);

        return (string) $allowList[$index];
    }

    /**
     * Pick one of the canonical multipliers used by the bundle's
     * `FundConverter::externalMultiplier` paths (1, 10, 100, 1000,
     * 10000, 100000, 1000000, 100000000). The list covers cents
     * (1, 10), milli-cents (100), satoshi (100000000), and the
     * four-decimal edge cases used by Stripe-like / Binance-like
     * gateways.
     *
     * @param Mt19937|null $engine optional seed; default seed is {@see self::DEFAULT_SEED}
     */
    public static function randomMultiplier(?Mt19937 $engine = null): int
    {
        $engine ??= new Mt19937(self::DEFAULT_SEED);
        $randomizer = new Randomizer($engine);

        $index = $randomizer->getInt(0, count(self::MULTIPLIERS) - 1);

        return self::MULTIPLIERS[$index];
    }

    private static function assertScale(int $scale): void
    {
        if ($scale < 0) {
            throw new \InvalidArgumentException(sprintf('Scale must be non-negative, %d given.', $scale));
        }

        if ($scale > 18) {
            throw new \InvalidArgumentException(sprintf('Scale must be at most 18 (max currency scale), %d given.', $scale));
        }
    }
}
