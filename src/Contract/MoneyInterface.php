<?php

declare(strict_types=1);

namespace Elrise\Finance\Bundle\Money\Contract;

use DateTimeImmutable;
use Elrise\Finance\Bundle\Money\Currency\Currency;
use Elrise\Finance\Bundle\Money\Decimal\Decimal;
use JsonSerializable;

/**
 * Public contract of the `Money` value object.
 *
 * Every method that allocates arithmetic or comparison enforces
 * the receiver's currency as the
 * authoritative scale; converting between currencies goes through
 * the explicit `convert()` adapter, never through arithmetic. This
 * shape stays stable across the 1.x line; new operations are added
 * through default implementations on this interface.
 */
interface MoneyInterface extends JsonSerializable
{
    public function amount(): Decimal;

    public function currency(): Currency;

    /**
     * Canonical signed integer count of the smallest unit the
     * currency allows. For USD (scale=2) the value `100.50` returns
     * `10050`.
     */
    public function minorUnits(): int;

    /**
     * Canonical decimal string (no thousands separator, no symbol).
     * `Money::of('100.50', 'USD')->canonicalString()` returns
     * `"100.50"`.
     */
    public function canonicalString(): string;

    public function plus(self $other): self;

    public function minus(self $other): self;

    /**
     * Multiply the value by a numeric scalar; the result is
     * quantised to the receiver's currency scale with HALF_UP.
     */
    public function multipliedBy(string|int $multiplier): self;

    /**
     * Divide the value by a numeric scalar; the result is
     * quantised to the receiver's currency scale with HALF_UP.
     * Raises `\DivisionByZeroException` when the divisor is zero.
     */
    public function dividedBy(string|int $divisor): self;

    /**
     * Remainder after integer-style division by `$other`. Computed
     * as `self - other * floor(self / other)` at the receiver's
     * currency scale.
     */
    public function mod(self $other): self;

    public function negated(): self;

    public function abs(): self;

    /**
     * Compare `$this` against `$other`. When both instances share the
     * same currency, the comparison uses BCMath `bccomp` semantics on
     * the canonical amounts. When the currencies differ:
     *
     *   - if `$provider` is `null`, the method raises
     *     `CurrencyMismatchException` (the default behaviour);
     *   - if `$provider` is a non-null
     *     {@see ExchangeRateProviderInterface}, the method converts
     *     `$other` into `$this->currency` via the provider and compares
     *     the converted amount against `$this->amount`. The conversion
     *     direction is always into the receiver's currency.
     *
     * @return int -1 when $this < $other, 0 when equal, 1 when $this > $other
     */
    public function compare(self $other, ?\Elrise\Finance\Bundle\Money\Contract\ExchangeRateProviderInterface $provider = null): int;

    public function isZero(): bool;

    public function isPositive(): bool;

    public function isNegative(): bool;

    /**
     * Strict equality: same currency code and equal amount.
     * Returns `false` when currencies differ (does not throw).
     */
    public function equals(self $other): bool;

    /**
     * Largest-remainder allocation across `$parts` shares.
     *
     * The implementation distributes the integer residual minor
     * units deterministically by lower index. The returned list has
     * exactly `$parts` entries whose sum equals the receiver.
     *
     * @return list<self>
     */
    public function allocate(int $parts): array;

    /**
     * Convert to a different currency using an explicit exchange-rate
     * provider. Raises `CurrencyMismatchException` when
     * `$target` carries the same code as the receiver; raises
     * `ExchangeRateUnavailableException` when the provider cannot
     * produce a rate for the requested pair and timestamp.
     */
    public function convert(
        Currency $target,
        ExchangeRateProviderInterface $provider,
        ?DateTimeImmutable $at = null,
    ): self;

    /**
     * Display string: canonical value + space + ISO-4217 alpha-3
     * code. Locale-aware formatting and symbol rendering are not
     * part of the v1 contract.
     */
    public function format(?string $locale = null): string;

    /**
     * @return array{amount: string, currency: string}
     */
    public function jsonSerialize(): array;
}
