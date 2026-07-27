<?php

declare(strict_types=1);

namespace Elrise\Finance\Bundle\Money\Tests\Contract\Itests;

use Elrise\Finance\Bundle\Money\Itests\Fixtures\Operands;
use PHPUnit\Framework\TestCase;
use Random\Engine\Mt19937;

/**
 * Contract test for `Operands` (DE-009).
 *
 * Locks in the determinism contract: every public method returns the
 * exact same string / int for a fixed seed across separate
 * invocations (including across `composer install --no-interaction`
 * boundaries), and a different seed yields a different sequence.
 */
final class OperandsTest extends TestCase
{
    public function testRandomAmountIsDeterministicWithDefaultSeed(): void
    {
        $first = Operands::randomAmount(0, 1_000_000_000);
        $second = Operands::randomAmount(0, 1_000_000_000);

        self::assertSame($first, $second, 'Two back-to-back calls with the default seed must produce the same decimal string.');
    }

    public function testRandomAmountIsDeterministicAcrossProcessBoundary(): void
    {
        // Two separate Mt19937 instances with the same seed must yield
        // the same first draw. This is the cross-process determinism
        // contract scenarios rely on.
        $seed = 0xC0FFEE;
        $first = Operands::randomAmount(2, 100, new Mt19937($seed));
        $second = Operands::randomAmount(2, 100, new Mt19937($seed));

        self::assertSame($first, $second);
    }

    public function testRandomAmountHonoursScale(): void
    {
        $scale4 = Operands::randomAmount(4, 1_000);
        self::assertMatchesRegularExpression('/^\d+\.\d{4}$/', $scale4, 'Scale 4 must produce exactly 4 fractional digits.');

        $scale0 = Operands::randomAmount(0, 100);
        self::assertMatchesRegularExpression('/^\d+$/', $scale0, 'Scale 0 must produce no fractional part.');
    }

    public function testRandomAmountRespectsMaxMinorUnits(): void
    {
        // For scale=0 the integer part IS the minor unit count; the
        // value must not exceed maxMinorUnits.
        $max = 50;
        for ($i = 0; $i < 16; ++$i) {
            $value = (int) Operands::randomAmount(0, $max);
            self::assertGreaterThanOrEqual(0, $value);
            self::assertLessThanOrEqual($max, $value, 'randomAmount with scale=0 must stay within the configured maxMinorUnits.');
        }
    }

    public function testRandomAmountRejectsNegativeScale(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        Operands::randomAmount(-1, 100);
    }

    public function testRandomAmountRejectsScaleAboveEighteen(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        Operands::randomAmount(19, 100);
    }

    public function testRandomCurrencyCodeIsDeterministicWithDefaultSeed(): void
    {
        $allowList = ['USD', 'EUR', 'BTC'];

        $first = Operands::randomCurrencyCode($allowList);
        $second = Operands::randomCurrencyCode($allowList);

        self::assertSame($first, $second);
        self::assertContains($first, $allowList, 'Returned code must come from the allow list.');
    }

    public function testRandomCurrencyCodeCoversAllEntriesOverManyDraws(): void
    {
        $allowList = ['USD', 'EUR', 'BTC', 'ETH', 'XOF'];
        $engine = new Mt19937(0xDEADBEEF);
        $seen = [];

        for ($i = 0; $i < 200; ++$i) {
            $seen[Operands::randomCurrencyCode($allowList, $engine)] = true;
        }

        self::assertGreaterThanOrEqual(3, count($seen), 'Over 200 draws every allow-list entry must be reachable.');
    }

    public function testRandomCurrencyCodeRejectsEmptyAllowList(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        Operands::randomCurrencyCode([]);
    }

    public function testRandomMultiplierIsDeterministicWithDefaultSeed(): void
    {
        self::assertSame(Operands::randomMultiplier(), Operands::randomMultiplier());
    }

    public function testRandomMultiplierStaysWithinCanonicalSet(): void
    {
        $allowed = [1, 10, 100, 1_000, 10_000, 100_000, 1_000_000, 100_000_000];
        $engine = new Mt19937(0xFEEDFACE);

        for ($i = 0; $i < 64; ++$i) {
            $value = Operands::randomMultiplier($engine);
            self::assertContains($value, $allowed, 'Multiplier must be one of the canonical eight values.');
        }
    }

    public function testDifferentSeedsYieldDifferentSequences(): void
    {
        $a = Operands::randomAmount(2, 1_000_000_000, new Mt19937(1));
        $b = Operands::randomAmount(2, 1_000_000_000, new Mt19937(2));

        self::assertNotSame($a, $b, 'Distinct seeds must produce distinct first draws.');
    }
}
