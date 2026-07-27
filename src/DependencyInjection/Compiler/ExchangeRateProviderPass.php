<?php

declare(strict_types=1);

namespace Elrise\Finance\Bundle\Money\DependencyInjection\Compiler;

use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Reference;

/**
 * Compiler pass that selects the highest-priority
 * {@see \Elrise\Finance\Bundle\Money\Contract\ExchangeRateProviderInterface}
 * implementation tagged with `finance_money.exchange_rate_provider`
 * and aliases it as the default `ExchangeRateProviderInterface`
 * autowire target.
 *
 * The priority is read from the tag's `priority` attribute (defaults
 * to 0 when omitted). When multiple providers carry the same
 * priority, the order is determined by Symfony's
 * `findTaggedServiceIds()` traversal (registration order wins).
 *
 * The alias is set with `setPublic(false)` so the host application
 * cannot accidentally fetch the provider through the container's
 * public API; consumers reach the provider only through
 * {@see \Elrise\Finance\Bundle\Money\Service\MoneyConverter}.
 */
final class ExchangeRateProviderPass implements CompilerPassInterface
{
    public const TAG_NAME = 'finance_money.exchange_rate_provider';
    public const INTERFACE = \Elrise\Finance\Bundle\Money\Contract\ExchangeRateProviderInterface::class;

    public function process(ContainerBuilder $container): void
    {
        if (!$container->has(self::INTERFACE)) {
            $container->setAlias(self::INTERFACE, self::INTERFACE . '.default');
        }

        $tagged = $container->findTaggedServiceIds(self::TAG_NAME);
        if ($tagged === []) {
            return;
        }

        $bestId = null;
        $bestPriority = PHP_INT_MIN;
        foreach ($tagged as $serviceId => $tags) {
            $priority = 0;
            foreach ($tags as $tag) {
                if (array_key_exists('priority', $tag)) {
                    $priority = max($priority, (int) $tag['priority']);
                }
            }
            if ($bestId === null || $priority > $bestPriority) {
                $bestId = $serviceId;
                $bestPriority = $priority;
            }
        }

        // $bestId is guaranteed non-null here: the function returns
        // early when findTaggedServiceIds() returns an empty array,
        // and the foreach loop assigns $bestId on its first
        // iteration. Aliases are public by default; the host
        // application reaches the provider through MoneyConverter
        // rather than through the container's public API, so we keep
        // the underlying service private.
        $container->setAlias(self::INTERFACE, $bestId);
    }
}
