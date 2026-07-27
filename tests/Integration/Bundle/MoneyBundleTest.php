<?php

declare(strict_types=1);

namespace Elrise\Finance\Bundle\Money\Tests\Integration\Bundle;

use DateTimeImmutable;
use Elrise\Finance\Bundle\Money\Contract\CurrencyRegistryInterface;
use Elrise\Finance\Bundle\Money\Contract\ExchangeRateProviderInterface;
use Elrise\Finance\Bundle\Money\Currency\Currency;
use Elrise\Finance\Bundle\Money\Currency\CurrencyRegistry;
use Elrise\Finance\Bundle\Money\Decimal\Decimal;
use Elrise\Finance\Bundle\Money\DependencyInjection\Compiler\ExchangeRateProviderPass;
use Elrise\Finance\Bundle\Money\FinanceMoneyBundle;
use Elrise\Finance\Bundle\Money\Service\MoneyConverter;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Pass\CompilerPassInterface as DICompilerPassInterface;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\HttpKernel\Bundle\Bundle;

/**
 * Integration test for the finance-money-bundle DI wiring (DE-017).
 *
 * Boots a minimal Symfony-style container manually (we do not depend
 * on `framework-bundle` for the integration test; the bundle's
 * `Bundle` + `Extension` + `CompilerPass` interface contract is
 * exercised against the raw `ContainerBuilder` from
 * `symfony/http-kernel` + `symfony/dependency-injection`).
 *
 * Covers the documented contracts:
 *   - the default `InMemoryExchangeRateProvider` is registered
 *     automatically and aliases the
 *     `ExchangeRateProviderInterface` autowire target;
 *   - a user-defined tagged provider overrides the default;
 *   - `MoneyConverter` is autowired with the alias target.
 */
final class MoneyBundleTest extends TestCase
{
    public function testDefaultProviderIsRegisteredAndAliased(): void
    {
        $container = $this->buildContainer();
        $registry = $this->buildRegistry();

        $this->assertTrue($container->has(\Elrise\Finance\Bundle\Money\ExchangeRate\InMemoryExchangeRateProvider::class));
        $this->assertTrue($container->has(ExchangeRateProviderInterface::class));
    }

    public function testCustomTaggedProviderOverridesDefault(): void
    {
        $customId = 'app.custom_exchange_rate_provider';

        $container = $this->buildContainer(function (ContainerBuilder $c) use ($customId): void {
            $c->register($customId, StubProvider::class)
                ->setArguments([self::rate('USD/BTC', '0.00002000', 8)])
                ->setPublic(true)
                ->addTag('finance_money.exchange_rate_provider', ['priority' => 100]);
        });
        $registry = $this->buildRegistry();

        $this->assertTrue($container->has(ExchangeRateProviderInterface::class));

        $alias = $container->getAlias(ExchangeRateProviderInterface::class);
        $this->assertSame($customId, (string) $alias);
    }

    public function testMoneyConverterIsAutowireable(): void
    {
        $container = $this->buildContainer();
        $currencies = [
            Currency::crypto('USDT', 6),
            Currency::crypto('BTC', 8),
        ];

        $container->register('stub_registry', CurrencyRegistry::class)
            ->setFactory([CurrencyRegistry::class, 'mutable'])
            ->setArguments([$currencies, 1])
            ->setPublic(true);
        $container->setAlias(CurrencyRegistryInterface::class, 'stub_registry');

        $container->getDefinition(MoneyConverter::class)
            ->setPublic(true);

        $container->compile();
        $converter = $container->get(MoneyConverter::class);

        self::assertInstanceOf(MoneyConverter::class, $converter);
    }

    private function buildContainer(?\Closure $extraRegistration = null): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $container->setParameter('container.dumper.inline_factories', true);

        // Manually load the bundle's services config.
        $loader = new \Symfony\Component\DependencyInjection\Loader\PhpFileLoader(
            $container,
            new \Symfony\Component\Config\FileLocator(__DIR__ . '/../../../src/Resources/config'),
        );
        $loader->load('services.php');

        // Run the bundle's compiler pass.
        (new ExchangeRateProviderPass())->process($container);

        if ($extraRegistration !== null) {
            $extraRegistration($container);
            (new ExchangeRateProviderPass())->process($container);
        }

        return $container;
    }

    private function buildRegistry(): CurrencyRegistryInterface
    {
        $usdt = Currency::crypto('USDT', 6);
        $btc = Currency::crypto('BTC', 8);

        return CurrencyRegistry::mutable([$usdt, $btc], 1);
    }

    private static function rate(string $pair, string $value, int $scale): Decimal
    {
        return Decimal::of($value, $scale);
    }
}
