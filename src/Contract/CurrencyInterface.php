<?php

declare(strict_types=1);

namespace Elrise\Finance\Bundle\Money\Contract;

/**
 * Public contract of an immutable currency value object.
 *
 * The bundle treats currency metadata as configuration, not as
 * application data: instances are `final readonly`, equality is
 * identity by code, and there are no setters. Hot-path code MAY
 * cache the instance returned by the registry without copying it.
 */
interface CurrencyInterface
{
    /**
     * Canonical upper-case code (ISO-4217 alpha-3 for fiat, the
     * canonical token code for crypto and custom).
     */
    public function code(): string;

    /**
     * ISO-4217 numeric code when available (e.g. `"840"` for USD),
     * or `null` for crypto and custom currencies that do not have
     * one.
     */
    public function numericCode(): ?string;

    /**
     * Number of fractional digits. `0` for zero-decimal fiat (JPY,
     * XOF, KRW), `2` for typical fiat, up to `18` for crypto
     * (ETH wei). Bounded by `int8` for the public catalogue.
     */
    public function scale(): int;

    /**
     * Currency kind discriminator.
     */
    public function type(): \Elrise\Finance\Bundle\Money\Currency\CurrencyType;

    /**
     * Preferred display symbol. Defaults to the code when the
     * catalogue entry did not declare one.
     */
    public function symbol(): string;

    /**
     * English name. Defaults to the code when the catalogue entry
     * did not declare one.
     */
    public function name(): string;

    /**
     * Identity by `code()` only. Two currencies with the same code
     * but different scale / symbol / name are considered the same
     * currency; the registry always returns the canonical entry
     * for a given code.
     */
    public function isSameCurrency(self $other): bool;
}
