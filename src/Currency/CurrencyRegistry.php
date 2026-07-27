<?php

declare(strict_types=1);

namespace Elrise\Finance\Bundle\Money\Currency;

use Elrise\Finance\Bundle\Money\Contract\CurrencyRegistryInterface;
use Elrise\Finance\Bundle\Money\Exception\ImmutableRegistryException;
use Elrise\Finance\Bundle\Money\Exception\UnknownCurrencyException;

/**
 * In-memory currency registry.
 *
 * Two factory entry points:
 *
 * - `CurrencyRegistry::fromCatalogue(...)` returns an **immutable**
 *   registry that ships with the curated catalogue and rejects
 *   `register` with `ImmutableRegistryException`. This is the
 *   default shipped by the bundle.
 *
 * - `CurrencyRegistry::mutable()` returns a **mutable** registry
 *   that accepts `register` calls. Host applications use this to
 *   extend the catalogue with their own codes (custom currencies,
 *   chain-specific tokens, etc.) at boot time.
 *
 * Lookups are O(1) hash-map reads; `all` and `byType` return
 * defensive copies. The registry stores no global state beyond the
 * map and is safe to share across long-running workers (RoadRunner,
 * Swoole, FrankenPHP) without further synchronisation.
 */
final class CurrencyRegistry implements CurrencyRegistryInterface
{
    /**
     * @param array<string, Currency> $currencies    keyed by upper-case code
     */
    private function __construct(
        private array $currencies,
        private readonly int $catalogueVersion,
        private readonly bool $mutable,
    )
    {
    }

    /**
     * Build the default immutable registry with the curated
     * catalogue loaded at construction time.
     *
     * @param Currency[] $catalogue
     */
    public static function fromCatalogue(array $catalogue, int $catalogueVersion): self
    {
        $map = self::indexByCode($catalogue);

        return new self($map, $catalogueVersion, false);
    }

    /**
     * Build a fresh mutable registry, optionally seeded with the
     * curated catalogue. The returned registry accepts `register`
     * calls; pre-existing entries may be replaced.
     *
     * @param Currency[] $seed
     */
    public static function mutable(array $seed = [], int $catalogueVersion = 0): self
    {
        $map = self::indexByCode($seed);

        return new self($map, $catalogueVersion, true);
    }

    public function has(string $code): bool
    {
        return array_key_exists(self::normaliseCode($code), $this->currencies);
    }

    public function get(string $code): Currency
    {
        $key = self::normaliseCode($code);
        if (!array_key_exists($key, $this->currencies)) {
            throw new UnknownCurrencyException(
                sprintf('Unknown currency code "%s".', $code),
                ['code' => $key, 'catalogue_version' => $this->catalogueVersion],
            );
        }

        return $this->currencies[$key];
    }

    public function tryGet(string $code): ?Currency
    {
        $key = self::normaliseCode($code);

        return array_key_exists($key, $this->currencies) ? $this->currencies[$key] : null;
    }

    public function all(): array
    {
        return $this->currencies;
    }

    public function byType(CurrencyType $type): array
    {
        $out = [];
        foreach ($this->currencies as $code => $currency) {
            if ($currency->type() === $type) {
                $out[$code] = $currency;
            }
        }

        return $out;
    }

    public function register(Currency $currency): void
    {
        if (!$this->mutable) {
            throw new ImmutableRegistryException(
                sprintf(
                    'Cannot register currency "%s" on an immutable registry; use CurrencyRegistry::mutable().',
                    $currency->code(),
                ),
                ['code' => $currency->code()],
            );
        }

        $this->currencies[$currency->code()] = $currency;
    }

    public function catalogueVersion(): int
    {
        return $this->catalogueVersion;
    }

    public function isMutable(): bool
    {
        return $this->mutable;
    }

    /**
     * @param Currency[] $currencies
     *
     * @return array<string, Currency>
     */
    private static function indexByCode(array $currencies): array
    {
        $map = [];
        foreach ($currencies as $currency) {
            $map[$currency->code()] = $currency;
        }

        return $map;
    }

    private static function normaliseCode(string $code): string
    {
        return strtoupper(trim($code));
    }
}
