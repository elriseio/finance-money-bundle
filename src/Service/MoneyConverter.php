<?php

declare(strict_types=1);

namespace Elrise\Finance\Bundle\Money\Service;

use DateTimeImmutable;
use Elrise\Finance\Bundle\Money\Contract\CurrencyRegistryInterface;
use Elrise\Finance\Bundle\Money\Contract\ExchangeRateProviderInterface;
use Elrise\Finance\Bundle\Money\Currency\Currency;
use Elrise\Finance\Bundle\Money\Decimal\Decimal;
use Elrise\Finance\Bundle\Money\Exception\ExchangeRateUnavailableException;
use Elrise\Finance\Bundle\Money\Money;

/**
 * Thin conversion service that wraps a provider, a registry, and
 * an optional clock into a single fluent entry point.
 *
 * `MoneyConverter` does NOT alter {@see Money}'s contract or
 * hide the conversion cost — the type makes the conversion
 * explicit at the call site and `Money` stays a pure value object.
 * The service exists so call sites that reuse the same provider
 * across a request, session, or handler do not have to thread the
 * provider through every {@see Money::convert()} invocation.
 *
 * Caching, multi-source aggregation, and freshness checks are
 * provider concerns (per {@see ExchangeRateProviderInterface}
 * docblock); the service MUST NOT introduce its own cache.
 */
final readonly class MoneyConverter
{
    public function __construct(
        private ExchangeRateProviderInterface $provider,
        private CurrencyRegistryInterface $registry,
        private ?DateTimeImmutable $now = null,
    )
    {
    }

    /**
     * Convert `$money` into the target currency through the
     * configured provider. The target may be passed as a
     * `Currency` instance or as a three-letter ISO code resolved
     * through the registry. The optional `$at` timestamp overrides
     * the injected clock for the duration of this call.
     *
     * Exceptions thrown by {@see Money::convert()} (notably
     * {@see \Elrise\Finance\Bundle\Money\Exception\CurrencyMismatchException}
     * and {@see ExchangeRateUnavailableException}) propagate
     * unchanged so callers can distinguish "no rate" from "bad
     * input" uniformly.
     */
    public function convert(Money $money, Currency|string $target, ?DateTimeImmutable $at = null): Money
    {
        return $money->convert($this->resolveTarget($target), $this->provider, $at ?? $this->now());
    }

    /**
     * Return the provider's multiplicative rate for `$from -> $to`
     * at `$at` (or the injected clock). Throws
     * {@see ExchangeRateUnavailableException} with the same
     * payload shape {@see Money::convert()} uses when the
     * provider returns `null`.
     *
     * @throws ExchangeRateUnavailableException
     */
    public function rate(Currency $from, Currency|string $to, ?DateTimeImmutable $at = null): Decimal
    {
        $target = $this->resolveTarget($to);
        $effectiveAt = $at ?? $this->now();
        $rate = $this->provider->getRate($from, $target, $effectiveAt);
        if ($rate === null) {
            throw new ExchangeRateUnavailableException(
                sprintf(
                    'No exchange rate from %s to %s at %s.',
                    $from->code(),
                    $target->code(),
                    $effectiveAt->format(DATE_ATOM),
                ),
                [
                    'from' => $from->code(),
                    'to' => $target->code(),
                    'as_of' => $effectiveAt->format(DATE_ATOM),
                    'source' => $this->provider::class,
                ],
            );
        }

        return $rate;
    }

    /**
     * Immutable provider override for tests and ad-hoc scoping.
     * Returns a new `MoneyConverter` whose `convert()` / `rate()`
     * calls use the override provider; the registry and clock
     * are carried over unchanged.
     */
    public function with(ExchangeRateProviderInterface $provider): self
    {
        return new self($provider, $this->registry, $this->now);
    }

    /**
     * Convert every element of `$monies` into the target currency,
     * applying the same `$at` timestamp (or the same `now()` value
     * when `$at` is `null`) to every element. The target is
     * resolved through the registry exactly once.
     *
     * Input order is preserved in the output; an empty iterable
     * returns `[]`.
     *
     * @param iterable<Money> $monies
     *
     * @return list<Money>
     */
    public function convertAll(iterable $monies, Currency|string $target, ?DateTimeImmutable $at = null): array
    {
        $resolvedTarget = $this->resolveTarget($target);
        $effectiveAt = $at ?? $this->now();

        $out = [];
        foreach ($monies as $money) {
            $out[] = $money->convert($resolvedTarget, $this->provider, $effectiveAt);
        }

        return $out;
    }

    /**
     * Convert every element of `$monies` into the target currency
     * and fold the result into a single `Money` via `Money::plus()`.
     *
     * Throws `\InvalidArgumentException` when `$monies` is empty
     * (a zero-element basket has no defined target-currency sum;
     * the bundle's {@see \Elrise\Finance\Bundle\Money\Exception\DomainException}
     * base is abstract and the empty-basket condition is an input
     * validation failure rather than a domain rule).
     *
     * @param iterable<Money> $monies
     */
    public function sum(iterable $monies, Currency|string $target, ?DateTimeImmutable $at = null): Money
    {
        $converted = $this->convertAll($monies, $target, $at);

        if ($converted === []) {
            throw new \InvalidArgumentException(
                'Cannot sum zero elements into a target currency.',
            );
        }

        $total = $converted[0];
        $count = count($converted);
        for ($i = 1; $i < $count; ++$i) {
            $total = $total->plus($converted[$i]);
        }

        return $total;
    }

    private function resolveTarget(Currency|string $target): Currency
    {
        if ($target instanceof Currency) {
            return $target;
        }

        return $this->registry->get($target);
    }

    private function now(): DateTimeImmutable
    {
        return $this->now ?? new DateTimeImmutable();
    }
}
