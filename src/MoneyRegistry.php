<?php

declare(strict_types=1);

namespace Elrise\Finance\Bundle\Money;

use Elrise\Finance\Bundle\Money\Contract\CurrencyRegistryInterface;

/**
 * Process-wide holder for the default currency registry used by
 * {@see Money} when a static factory receives a code string instead
 * of a `Currency` instance.
 *
 * The holder lives outside the `Money` value object because PHP
 * forbids static properties on `readonly` classes; it carries a
 * single mutable slot whose lifetime is the request / worker
 * lifetime. Symfony Bundle integration (Wave 3) wires the holder
 * automatically through the container; tests install the registry
 * inline.
 *
 * This class is intentionally minimal and is NOT part of the
 * public value-object contract; the only documented surface is
 * `Money::setDefaultRegistry()` and `Money::of(..., 'CODE')` itself.
 */
final class MoneyRegistry
{
    private static ?CurrencyRegistryInterface $defaultRegistry = null;

    public static function setDefault(CurrencyRegistryInterface $registry): void
    {
        self::$defaultRegistry = $registry;
    }

    public static function getDefault(): ?CurrencyRegistryInterface
    {
        return self::$defaultRegistry;
    }

    /**
     * @internal used by {@see Money::of()} when the supplied currency
     *           argument is a string code; not part of the public API.
     */
    public static function reset(): void
    {
        self::$defaultRegistry = null;
    }
}
