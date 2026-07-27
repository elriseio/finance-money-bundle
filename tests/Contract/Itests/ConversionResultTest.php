<?php

declare(strict_types=1);

namespace Elrise\Finance\Bundle\Money\Tests\Contract\Itests;

use DateTimeImmutable;
use Elrise\Finance\Bundle\Money\Contract\ExchangeRateProviderInterface;
use Elrise\Finance\Bundle\Money\Currency\Currency;
use Elrise\Finance\Bundle\Money\Decimal\Decimal;
use Elrise\Finance\Bundle\Money\ExchangeRate\InMemoryExchangeRateProvider;
use Elrise\Finance\Bundle\Money\Money;
use Elrise\Finance\Bundle\Money\ValueObject\ConversionResult;
use PHPUnit\Framework\TestCase;

/**
 * Contract test for the `ConversionResult` DTO and
 * `Money::convertWithMetadata()` (DE-021).
 *
 * Locks the DTO shape (5 fields), the default metadata factory
 * path on `InMemoryExchangeRateProvider` (`source = null`), and
 * the integration between `Money::convertWithMetadata()` and the
 * provider's `rateWithMetadata()` contract method.
 */
final class ConversionResultTest extends TestCase
{
    public function testDtoWithAllFields(): void
    {
        $usd = Currency::iso('USD');
        $from = Money::of('100.00', $usd);
        $to = Money::of('92.00', $usd);
        $at = new DateTimeImmutable('2026-07-27T00:00:00+00:00');

        $dto = new ConversionResult($from, $to, '0.92000000', 'cbr', $at);

        self::assertSame($from, $dto->from());
        self::assertSame($to, $dto->to());
        self::assertSame('0.92000000', $dto->rate());
        self::assertSame('cbr', $dto->source());
        self::assertSame($at, $dto->at());
    }

    public function testDtoWithOptionalFieldsNull(): void
    {
        $usd = Currency::iso('USD');
        $from = Money::of('100.00', $usd);
        $to = Money::of('92.00', $usd);

        $dto = new ConversionResult($from, $to, '0.92000000');

        self::assertNull($dto->source());
        self::assertNull($dto->at());
    }

    public function testInMemoryProviderDefaultSourceIsNull(): void
    {
        $usd = Currency::iso('USD');
        $eur = Currency::iso('EUR');
        $provider = new InMemoryExchangeRateProvider([
            'EUR/USD' => Decimal::of('1.10', 8),
        ]);

        $at = new DateTimeImmutable('2026-07-27T00:00:00+00:00');
        $dto = $provider->rateWithMetadata($eur, $usd, $at);

        self::assertSame('1.10000000', $dto->rate());
        self::assertNull($dto->source(), 'In-memory provider must default source to null.');
        self::assertSame($at, $dto->at());
    }

    public function testMoneyConvertWithMetadataReturnsConversionResult(): void
    {
        $usd = Currency::iso('USD');
        $eur = Currency::iso('EUR');
        $provider = new InMemoryExchangeRateProvider([
            'EUR/USD' => Decimal::of('1.10', 8),
        ]);

        $money = Money::of('100.00', $eur);

        $result = $money->convertWithMetadata($usd, $provider);

        self::assertInstanceOf(ConversionResult::class, $result);
        self::assertSame($money, $result->from());
        self::assertSame('1.10000000', $result->rate());
        self::assertNull($result->source());
        self::assertSame('USD', $result->to()->currency()->code());
        self::assertSame('110', $result->to()->canonicalString());
    }

    public function testMoneyConvertWithMetadataPopulatesSourceFromCustomProvider(): void
    {
        $usd = Currency::iso('USD');
        $eur = Currency::iso('EUR');

        $provider = new class implements ExchangeRateProviderInterface {
            public function getRate(Currency $from, Currency $to, DateTimeImmutable $at): Decimal
            {
                return Decimal::of('1.10', 8);
            }

            public function rateWithMetadata(Currency $from, Currency $to, DateTimeImmutable $at): ConversionResult
            {
                return new ConversionResult(
                    Money::zero($from),
                    Money::zero($to),
                    '1.10000000',
                    'ecb-feed-2026-07-27',
                    $at,
                );
            }
        };

        $money = Money::of('100.00', $eur);
        $result = $money->convertWithMetadata($usd, $provider);

        self::assertSame('ecb-feed-2026-07-27', $result->source());
    }
}
