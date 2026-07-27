<?php
/**
 * Service definitions for the finance-money-bundle (DE-017).
 *
 * The bundle ships with a single default
 * `ExchangeRateProviderInterface` implementation
 * ({@see \Elrise\Finance\Bundle\Money\ExchangeRate\InMemoryExchangeRateProvider})
 * tagged with `finance_money.exchange_rate_provider` at priority 0.
 * Host applications register their own providers at higher
 * priority; the
 * {@see \Elrise\Finance\Bundle\Money\DependencyInjection\Compiler\ExchangeRateProviderPass}
 * picks the highest-priority candidate at compile time.
 *
 * `MoneyConverter` references the `ExchangeRateProviderInterface`
 * alias (resolved by the compiler pass) rather than the concrete
 * provider service id, so swapping providers via the alias keeps
 * the wiring intact.
 */

declare(strict_types=1);

use Elrise\Finance\Bundle\Money\Contract\ExchangeRateProviderInterface;
use Elrise\Finance\Bundle\Money\DependencyInjection\Compiler\ExchangeRateProviderPass;
use Elrise\Finance\Bundle\Money\ExchangeRate\InMemoryExchangeRateProvider;
use Elrise\Finance\Bundle\Money\Service\MoneyConverter;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

return static function (ContainerConfigurator $container): void {
    $services = $container->services();

    $services->set(InMemoryExchangeRateProvider::class, InMemoryExchangeRateProvider::class)
        ->args([
            [], // rates map; host applications override via service decoration or a custom provider
        ])
        ->public()
        ->tag(ExchangeRateProviderPass::TAG_NAME, ['priority' => 0]);

    $services->set(MoneyConverter::class, MoneyConverter::class)
        ->autowire()
        ->autoconfigure(false)
        ->public();
};
