<?php

declare(strict_types=1);

namespace Elrise\Finance\Bundle\Money\Tests\Property\CurrencyRegistry;

use Elrise\Finance\Bundle\Money\Currency\Currency;
use Elrise\Finance\Bundle\Money\Currency\CurrencyRegistry;
use Eris\Generators;
use Eris\TestTrait;
use PHPUnit\Framework\TestCase;

final class InvariantsTest extends TestCase
{
    use TestTrait;

    public function testRegistrationPreservesRegistryContracts(): void
    {
        $this->iterations = 1000;

        $this->forAll(Generators::choose(0, 25))->then(static function (int $registrations): void {
            $baseline = [Currency::crypto('BTC', 8), Currency::crypto('ETH', 18)];
            $registry = CurrencyRegistry::mutable($baseline, 1);

            for ($index = 0; $index < $registrations; $index++) {
                $currency = Currency::custom(sprintf('C%03d', $index));
                $registry->register($currency);

                self::assertTrue($registry->has($currency->code()), sprintf('Registry lost %s after registration.', $currency->code()));
                self::assertSame($currency, $registry->get($currency->code()), sprintf('Registry changed %s after registration.', $currency->code()));
            }

            self::assertCount(count($baseline) + $registrations, $registry->all());
        });
    }
}
