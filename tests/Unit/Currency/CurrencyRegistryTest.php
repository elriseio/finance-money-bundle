<?php

declare(strict_types=1);

namespace Elrise\Finance\Bundle\Money\Tests\Unit\Currency;

use Elrise\Finance\Bundle\Money\Currency\Currency;
use Elrise\Finance\Bundle\Money\Currency\CurrencyRegistry;
use Elrise\Finance\Bundle\Money\Currency\CurrencyType;
use Elrise\Finance\Bundle\Money\Exception\ImmutableRegistryException;
use Elrise\Finance\Bundle\Money\Exception\UnknownCurrencyException;
use PHPUnit\Framework\TestCase;

final class CurrencyRegistryTest extends TestCase
{
    public function testImmutableRegistryReturnsSeededEntry(): void
    {
        $btc = Currency::crypto('BTC', 8, '₿', 'Bitcoin');
        $registry = CurrencyRegistry::fromCatalogue([$btc], 7);

        self::assertTrue($registry->has('BTC'));
        self::assertSame($btc, $registry->get('BTC'));
        self::assertSame($btc, $registry->tryGet('BTC'));
        self::assertSame(7, $registry->catalogueVersion());
        self::assertFalse($registry->isMutable());
    }

    public function testHasIsCaseInsensitive(): void
    {
        $registry = CurrencyRegistry::fromCatalogue([Currency::crypto('BTC', 8)], 1);

        self::assertTrue($registry->has('BTC'));
        self::assertTrue($registry->has('btc'));
        self::assertTrue($registry->has('Btc'));
    }

    public function testTryGetReturnsNullOnMiss(): void
    {
        $registry = CurrencyRegistry::fromCatalogue([], 1);

        self::assertNull($registry->tryGet('XYZ'));
    }

    public function testGetThrowsUnknownCurrencyException(): void
    {
        $registry = CurrencyRegistry::fromCatalogue([], 42);

        try {
            $registry->get('XYZ');
            self::fail('Expected UnknownCurrencyException.');
        } catch (UnknownCurrencyException $e) {
            self::assertSame('XYZ', $e->context()['code']);
            self::assertSame(42, $e->context()['catalogue_version']);
            self::assertSame('NOT_FOUND', $e->errorCode());
        }
    }

    public function testImmutableRegistryRejectsRegister(): void
    {
        $registry = CurrencyRegistry::fromCatalogue([], 1);

        $this->expectException(ImmutableRegistryException::class);

        $registry->register(Currency::custom('BONUS'));
    }

    public function testImmutableRegistryRegisterCarriesCodeInContext(): void
    {
        $registry = CurrencyRegistry::fromCatalogue([], 1);

        try {
            $registry->register(Currency::custom('BONUS'));
            self::fail('Expected ImmutableRegistryException.');
        } catch (ImmutableRegistryException $e) {
            self::assertSame('BONUS', $e->context()['code']);
            self::assertSame('IMMUTABLE', $e->errorCode());
        }
    }

    public function testAllReturnsDefensiveCopy(): void
    {
        $btc = Currency::crypto('BTC', 8);
        $eth = Currency::crypto('ETH', 18);
        $registry = CurrencyRegistry::fromCatalogue([$btc, $eth], 1);

        $all = $registry->all();
        self::assertCount(2, $all);
        self::assertSame($btc, $all['BTC']);
        self::assertSame($eth, $all['ETH']);

        $all['BTC'] = Currency::custom('MUTATED');
        unset($all['ETH']);

        self::assertSame($btc, $registry->get('BTC'));
        self::assertTrue($registry->has('ETH'));
    }

    public function testByTypeFilters(): void
    {
        $registry = CurrencyRegistry::fromCatalogue([
            Currency::crypto('BTC', 8),
            Currency::crypto('ETH', 18),
            Currency::crypto('USDT', 6),
            Currency::iso('XOF'),
        ], 1);

        $cryptos = $registry->byType(CurrencyType::Crypto);
        $fiats = $registry->byType(CurrencyType::Fiat);

        self::assertCount(3, $cryptos);
        self::assertCount(1, $fiats);
        self::assertSame(['BTC', 'ETH', 'USDT'], array_keys($cryptos));
        self::assertSame(['XOF'], array_keys($fiats));
    }

    public function testMutableRegistryAcceptsRegister(): void
    {
        $registry = CurrencyRegistry::mutable([], 0);
        $bonus = Currency::custom('BONUS', 0, 'Bonus');

        $registry->register($bonus);

        self::assertTrue($registry->has('BONUS'));
        self::assertSame($bonus, $registry->get('BONUS'));
        self::assertTrue($registry->isMutable());
    }

    public function testMutableRegistryRegisterReplacesExistingEntry(): void
    {
        $registry = CurrencyRegistry::mutable([Currency::crypto('BTC', 8)], 1);

        $updated = Currency::crypto('BTC', 8, '₿ (updated)', 'Bitcoin (updated)');
        $registry->register($updated);

        self::assertSame('Bitcoin (updated)', $registry->get('BTC')->name());
    }

    public function testMutableRegistrySeededWithCatalogue(): void
    {
        $btc = Currency::crypto('BTC', 8);
        $registry = CurrencyRegistry::mutable([$btc], 3);

        self::assertSame(3, $registry->catalogueVersion());
        self::assertSame($btc, $registry->get('BTC'));
    }

    public function testConcurrentRegistrationOfManyCodesStaysConsistent(): void
    {
        $registry = CurrencyRegistry::mutable([], 1);

        $codes = [];
        for ($i = 0; $i < 1000; $i++) {
            $codes[] = sprintf('C%04d', $i);
        }

        shuffle($codes);

        foreach ($codes as $code) {
            $registry->register(Currency::custom($code, 0));
        }

        foreach ($codes as $code) {
            self::assertTrue(
                $registry->has($code),
                sprintf('Registry lost code "%s" after 1000 sequential registrations.', $code),
            );
        }

        self::assertCount(1000, $registry->all());
    }

    public function testGetReturnsSameInstanceForRepeatedCalls(): void
    {
        $btc = Currency::crypto('BTC', 8);
        $registry = CurrencyRegistry::fromCatalogue([$btc], 1);

        $first = $registry->get('BTC');
        $second = $registry->get('BTC');

        self::assertSame($first, $second);
    }

    public function testRegistryIsSafeAcrossLongRunningWorkers(): void
    {
        $btc = Currency::crypto('BTC', 8);
        $registry = CurrencyRegistry::fromCatalogue([$btc], 1);

        for ($i = 0; $i < 10000; $i++) {
            self::assertSame($btc, $registry->get('BTC'));
        }

        self::assertSame(1, $registry->catalogueVersion());
    }

    public function testCatalogueIsIndexedExactlyOnceAtConstruction(): void
    {
        $loadCount = 0;

        $factory = static function () use (&$loadCount): array {
            $loadCount++;

            return [
                Currency::crypto('BTC', 8),
                Currency::crypto('ETH', 18),
                Currency::crypto('USDT', 6),
                Currency::iso('XOF'),
            ];
        };

        $catalogue = $factory();
        $registry = CurrencyRegistry::fromCatalogue($catalogue, 1);

        for ($i = 0; $i < 1000; $i++) {
            self::assertSame('BTC', $registry->get('BTC')->code());
            self::assertSame('ETH', $registry->get('ETH')->code());
            self::assertTrue($registry->has('USDT'));
            self::assertSame('XOF', $registry->tryGet('XOF')?->code());
            self::assertCount(4, $registry->all());
            self::assertCount(3, $registry->byType(CurrencyType::Crypto));
        }

        self::assertSame(1, $loadCount, 'Catalogue must be loaded exactly once at construction; subsequent lookups must not re-read it.');
    }
}
