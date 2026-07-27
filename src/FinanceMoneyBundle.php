<?php

declare(strict_types=1);

namespace Elrise\Finance\Bundle\Money;

use Elrise\Finance\Bundle\Money\DependencyInjection\Compiler\ExchangeRateProviderPass;
use Elrise\Finance\Bundle\Money\DependencyInjection\FinanceMoneyExtension;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\ExtensionInterface;
use Symfony\Component\HttpKernel\Bundle\Bundle;

/**
 * Symfony bundle entry point for the finance-money-bundle.
 *
 * The bundle registers:
 *
 *   - the {@see FinanceMoneyExtension} service definition loader;
 *   - the {@see ExchangeRateProviderPass} compiler pass that
 *     resolves the highest-priority
 *     {@see \Elrise\Finance\Bundle\Money\Contract\ExchangeRateProviderInterface}
 *     alias from tagged providers.
 *
 * Host applications add their own providers to the container via
 * the `finance_money.exchange_rate_provider` tag; the
 * {@see ExchangeRateProviderPass} picks the highest-priority
 * candidate at compile time.
 */
final class FinanceMoneyBundle extends Bundle
{
    public function getContainerExtension(): ExtensionInterface
    {
        return new FinanceMoneyExtension();
    }

    public function build(ContainerBuilder $container): void
    {
        parent::build($container);
        $container->addCompilerPass(new ExchangeRateProviderPass());
    }
}
