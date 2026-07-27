<?php

declare(strict_types=1);

namespace Elrise\Finance\Bundle\Money\DependencyInjection;

use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\Extension;
use Symfony\Component\DependencyInjection\Loader\PhpFileLoader;

/**
 * Bundle extension for the finance-money-bundle (DE-017).
 *
 * Loads `src/Resources/config/services.php` and exposes the bundle's
 * default wiring:
 *
 *   - `Elrise\Finance\Bundle\Money\ExchangeRate\InMemoryExchangeRateProvider`
 *     is registered as the default
 *     {@see \Elrise\Finance\Bundle\Money\Contract\ExchangeRateProviderInterface}
 *     implementation, tagged with `finance_money.exchange_rate_provider`
 *     at priority 0;
 *   - `Elrise\Finance\Bundle\Money\Service\MoneyConverter` is
 *     registered with autowiring so the host application can
 *     autowire the provider into the constructor;
 *   - `Elrise\Finance\Bundle\Money\DependencyInjection\Compiler\ExchangeRateProviderPass`
 *     is registered so the alias is built before the container is
 *     compiled.
 *
 * Host applications register their own providers via the
 * `finance_money.exchange_rate_provider` tag; the compiler pass
 * picks the highest-priority candidate.
 */
final class FinanceMoneyExtension extends Extension
{
    public function load(array $configs, ContainerBuilder $container): void
    {
        $loader = new PhpFileLoader($container, new FileLocator(__DIR__ . '/../Resources/config'));
        $loader->load('services.php');
    }
}
