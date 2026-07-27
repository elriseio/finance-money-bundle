<?php

declare(strict_types=1);

namespace Elrise\Finance\Bundle\Money\Contract;

use Elrise\Finance\Bundle\Money\Currency\CurrencyType;

/**
 * Public contract of the currency registry.
 *
 * The default registry is **immutable**: it ships with a curated
 * catalogue generated at build time and rejects `register` calls.
 * Mutable registries are obtained through
 * `CurrencyRegistry::mutable()` and exist for host applications
 * that need to register their own currencies at boot time.
 *
 * Lookups (`has`, `get`, `tryGet`) are O(1) hash-map reads and
 * allocate only when a `Currency` value object is returned; the
 * registry itself stores no global state beyond the in-memory map
 * and is safe to share across long-running workers.
 */
interface CurrencyRegistryInterface
{
    /**
     * Whether the registry has an entry for `$code`. The check is
     * case-insensitive on the input but the registry stores codes
     * upper-cased; both `"USD"` and `"usd"` return the same result.
     */
    public function has(string $code): bool;

    /**
     * Look up a currency by code. Throws `UnknownCurrencyException`
     * (DE-005) when the code is absent. The exception context
     * carries the requested `code` and the registry's
     * `catalogue_version`.
     */
    public function get(string $code): \Elrise\Finance\Bundle\Money\Currency\Currency;

    /**
     * Look up a currency by code, returning `null` on miss. Never
     * throws. Used by hot paths that need to degrade gracefully
     * when a host application registers a custom currency lazily.
     *
     * @return \Elrise\Finance\Bundle\Money\Currency\Currency|null
     */
    public function tryGet(string $code): ?\Elrise\Finance\Bundle\Money\Currency\Currency;

    /**
     * Defensive copy of all registered entries, keyed by upper-case
     * code. Mutating the returned array does not affect the
     * registry.
     *
     * @return array<string, \Elrise\Finance\Bundle\Money\Currency\Currency>
     */
    public function all(): array;

    /**
     * Defensive copy of all entries whose `type()` matches `$type`.
     *
     * @return array<string, \Elrise\Finance\Bundle\Money\Currency\Currency>
     */
    public function byType(CurrencyType $type): array;

    /**
     * Replace (or insert) the entry for `code($currency)`. On the
     * default immutable registry this throws
     * `ImmutableRegistryException` (DE-005); mutable registries
     * accept the call and refresh their internal map.
     */
    public function register(\Elrise\Finance\Bundle\Money\Currency\Currency $currency): void;
}
