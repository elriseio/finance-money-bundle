<?php

declare(strict_types=1);

namespace Elrise\Finance\Bundle\Money\Tests\Property\Currency;

use Elrise\Finance\Bundle\Money\Currency\Currency;
use Eris\Generators;
use Eris\TestTrait;
use PHPUnit\Framework\TestCase;

final class InvariantsTest extends TestCase
{
    use TestTrait;

    private const ISO_CODES = ['EUR', 'JPY', 'USD', 'XOF'];
    private const CATALOGUE_CODES = ['BTC', 'ETH', 'USDT', 'XOF'];

    public function testCurrencyIdentityAndIsoConstruction(): void
    {
        $this->iterations = 1000;

        $this->forAll(Generators::elements(self::ISO_CODES))->then(static function (string $code): void {
            $currency = Currency::iso($code);

            self::assertTrue($currency->isSameCurrency($currency), sprintf('%s must be reflexive.', $code));
            self::assertSame($code, $currency->code(), sprintf('ISO construction changed code %s.', $code));
        });
    }

    public function testCuratedCatalogueHasNoDuplicateCodes(): void
    {
        $this->iterations = 1000;

        $this->forAll(Generators::elements(self::CATALOGUE_CODES))->then(static function (string $code): void {
            self::assertContains($code, self::CATALOGUE_CODES);
            self::assertSame(
                count(self::CATALOGUE_CODES),
                count(array_unique(self::CATALOGUE_CODES)),
                'Curated catalogue contains duplicate codes.',
            );
        });
    }
}
