<?php

declare(strict_types=1);

namespace Elrise\Finance\Bundle\Money\Tests\Unit\Money;

use DateTimeImmutable;
use Elrise\Finance\Bundle\Money\Contract\ExchangeRateProviderInterface;
use Elrise\Finance\Bundle\Money\Currency\Currency;
use Elrise\Finance\Bundle\Money\Decimal\Decimal;
use Elrise\Finance\Bundle\Money\Exception\CurrencyMismatchException;
use Elrise\Finance\Bundle\Money\Exception\ExchangeRateUnavailableException;
use Elrise\Finance\Bundle\Money\ExchangeRate\InMemoryExchangeRateProvider;
use Elrise\Finance\Bundle\Money\Money;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ComparisonTest extends TestCase
{
    /**
     * @return iterable<string, array{Money, Money, int}>
     */
    public static function compareCasesProvider(): iterable
    {
        $usd = Currency::iso('USD');

        yield 'less-than' => [Money::of('1.00', $usd), Money::of('1.50', $usd), -1];
        yield 'equal' => [Money::of('1.00', $usd), Money::of('1.00', $usd), 0];
        yield 'greater-than' => [Money::of('2.00', $usd), Money::of('1.00', $usd), 1];
        yield 'negative-less-than' => [Money::of('-2.00', $usd), Money::of('-1.00', $usd), -1];
        yield 'negative-equal' => [Money::of('-1.00', $usd), Money::of('-1.00', $usd), 0];
    }

    #[DataProvider('compareCasesProvider')]
    public function testCompareReturnsSignedInteger(Money $a, Money $b, int $expected): void
    {
        self::assertSame($expected, $a->compare($b));
    }

    public function testCompareWithDifferentCurrenciesWithoutProviderRaises(): void
    {
        $a = Money::of('100.50', Currency::iso('USD'));
        $b = Money::of('100.50', Currency::iso('EUR'));

        $this->expectException(CurrencyMismatchException::class);
        $a->compare($b);
    }

    public function testCompareWithDifferentCurrenciesAndProviderConvertsOther(): void
    {
        // $this is the receiver (reference side). $other (EUR) must be
        // converted INTO $this->currency (USD) before comparison.
        $usd = Currency::iso('USD');
        $eur = Currency::iso('EUR');
        $provider = new InMemoryExchangeRateProvider([
            'EUR/USD' => Decimal::of('1.10', 8),
        ]);

        // 100 EUR * 1.10 = 110 USD. $a (USD 100) < $converted (USD 110),
        // so compare returns -1 ($a is less than $b).
        $a = Money::of('100.00', $usd);
        $b = Money::of('100.00', $eur);

        self::assertSame(-1, $a->compare($b, $provider));
    }

    public function testCompareWithDifferentCurrenciesAndProviderConvertsToReceiver(): void
    {
        // When $this is the foreign currency and $other is the
        // receiver currency, the conversion still goes INTO $this.
        $usd = Currency::iso('USD');
        $eur = Currency::iso('EUR');
        $provider = new InMemoryExchangeRateProvider([
            'USD/EUR' => Decimal::of('0.90', 8),
        ]);

        // 100 USD * 0.90 = 90 EUR. $a (EUR 100) > $converted (EUR 90),
        // so compare returns 1 ($a is greater than $b).
        $a = Money::of('100.00', $eur);
        $b = Money::of('100.00', $usd);

        self::assertSame(1, $a->compare($b, $provider));
    }

    public function testCompareWithSameCurrencyIgnoresProvider(): void
    {
        $usd = Currency::iso('USD');
        $provider = new InMemoryExchangeRateProvider([]);

        // Even with an empty provider (no rates), the compare
        // succeeds because same-currency compare ignores the provider.
        $a = Money::of('100.00', $usd);
        $b = Money::of('50.00', $usd);

        self::assertSame(1, $a->compare($b, $provider));
    }

    public function testCompareProviderExceptionPropagatesUnwrapped(): void
    {
        $usd = Currency::iso('USD');
        $eur = Currency::iso('EUR');

        $provider = new class implements ExchangeRateProviderInterface {
            public function getRate(Currency $from, Currency $to, DateTimeImmutable $at): ?Decimal
            {
                throw new ExchangeRateUnavailableException(
                    'network error',
                    ['from' => $from->code(), 'to' => $to->code()],
                );
            }

            public function rateWithMetadata(Currency $from, Currency $to, DateTimeImmutable $at): \Elrise\Finance\Bundle\Money\ValueObject\ConversionResult
            {
                throw new ExchangeRateUnavailableException(
                    'network error',
                    ['from' => $from->code(), 'to' => $to->code()],
                );
            }
        };

        $a = Money::of('100.00', $usd);
        $b = Money::of('100.00', $eur);

        $this->expectException(ExchangeRateUnavailableException::class);
        $a->compare($b, $provider);
    }

    public function testIsZeroOnZero(): void
    {
        $usd = Currency::iso('USD');

        self::assertTrue(Money::zero($usd)->isZero());
        self::assertFalse(Money::of('0.01', $usd)->isZero());
    }

    public function testIsPositiveAndIsNegative(): void
    {
        $usd = Currency::iso('USD');
        $pos = Money::of('100.50', $usd);
        $neg = Money::of('-100.50', $usd);
        $zero = Money::zero($usd);

        self::assertTrue($pos->isPositive());
        self::assertFalse($pos->isNegative());

        self::assertTrue($neg->isNegative());
        self::assertFalse($neg->isPositive());

        self::assertFalse($zero->isPositive());
        self::assertFalse($zero->isNegative());
    }

    public function testEqualsReturnsTrueForSameAmountAndCurrency(): void
    {
        $usd = Currency::iso('USD');
        $a = Money::of('100.50', $usd);
        $b = Money::of('100.50', $usd);

        self::assertTrue($a->equals($b));
    }

    public function testEqualsReturnsFalseForDifferentAmount(): void
    {
        $usd = Currency::iso('USD');
        $a = Money::of('100.50', $usd);
        $b = Money::of('100.51', $usd);

        self::assertFalse($a->equals($b));
    }

    public function testEqualsReturnsFalseForDifferentCurrencyWithoutThrowing(): void
    {
        $a = Money::of('100.50', Currency::iso('USD'));
        $b = Money::of('100.50', Currency::iso('EUR'));

        self::assertFalse($a->equals($b), 'equals must be lenient on currency mismatch and return false.');
    }

    public function testEqualsReturnsTrueForZeroAcrossDifferentInstances(): void
    {
        $usd = Currency::iso('USD');
        $a = Money::zero($usd);
        $b = Money::fromMinor(0, $usd);

        self::assertTrue($a->equals($b));
    }
}
