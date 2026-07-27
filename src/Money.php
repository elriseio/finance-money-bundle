<?php

declare(strict_types=1);

namespace Elrise\Finance\Bundle\Money;

use DateTimeImmutable;
use Elrise\Finance\Bundle\Money\Contract\CurrencyRegistryInterface;
use Elrise\Finance\Bundle\Money\Contract\ExchangeRateProviderInterface;
use Elrise\Finance\Bundle\Money\Contract\MoneyInterface;
use Elrise\Finance\Bundle\Money\Currency\Currency;
use Elrise\Finance\Bundle\Money\Decimal\Decimal;
use Elrise\Finance\Bundle\Money\Decimal\RoundingMode;
use Elrise\Finance\Bundle\Money\Exception\CurrencyMismatchException;
use Elrise\Finance\Bundle\Money\Exception\DivisionByZeroException;
use Elrise\Finance\Bundle\Money\Exception\ExchangeRateUnavailableException;
use Elrise\Finance\Bundle\Money\Exception\UnknownCurrencyException;
use Elrise\Finance\Bundle\Money\MoneyRegistry;
use InvalidArgumentException;

/**
 * Immutable monetary value object.
 *
 * The class is `final readonly`; every arithmetic and comparison
 * operation returns a new instance and never mutates the receiver.
 * Currency mismatch is rejected up-front in every binary operation;
 * cross-currency combination is the sole responsibility of
 * `convert()` and always requires an explicit rate provider.
 *
 * Static factories accept either a `Currency` instance or a string
 * code. The string path resolves through a process-wide default
 * registry that the host application installs via
 * `setDefaultRegistry()`; the bundle ships without a default and
 * raises `UnknownCurrencyException` on the first call that needs
 * one. The Symfony Bundle container wires the registry at boot.
 */
final readonly class Money implements MoneyInterface
{
    /**
     * Internal scale used for the multiplicative rate in
     * {@see convert()}. Eight fractional digits is enough to express
     * the reference CBR / ECB / EBR rate precision without inflating
     * the hot-path allocation budget.
     */
    private const RATE_SCALE = 8;

    private function __construct(
        private Decimal $amount,
        private Currency $currency,
    )
    {
    }

    /**
     * Build from a canonical decimal value (string or int) at the
     * currency's authoritative scale. `Money::of('100.50', 'USD')`
     * means one hundred and fifty cents; `Money::of(100, 'USD')`
     * means ten thousand cents.
     */
    public static function of(string|int $amount, Currency|string $currency): self
    {
        $resolved = self::resolveCurrency($currency);
        $decimal = Decimal::of($amount, $resolved->scale());

        return new self($decimal, $resolved);
    }

    public static function zero(Currency $currency): self
    {
        return new self(Decimal::zero($currency->scale()), $currency);
    }

    /**
     * Build from the integer minor-unit count. `Money::fromMinor(10050, USD)`
     * yields `"100.50 USD"`; the negative form preserves sign.
     */
    public static function fromMinor(int $minorUnits, Currency $currency): self
    {
        $decimal = Decimal::fromMinor($minorUnits, $currency->scale());

        return new self($decimal, $currency);
    }

    /**
     * Build from a canonical decimal string at the currency's
     * authoritative scale. The string's own scale is informational
     * only; the currency scale always wins.
     */
    public static function fromCanonicalString(string $value, Currency $currency): self
    {
        $decimal = Decimal::fromCanonicalString($value)->quantize(
            $currency->scale(),
            RoundingMode::HALF_UP,
        );

        return new self($decimal, $currency);
    }

    /**
     * Best-effort build from arbitrary input. Returns `null` for any
     * value the engine cannot parse into the requested currency,
     * including type drift (float, object other than Money / Decimal)
     * and amount-vs-currency mismatches. The factory never throws.
     */
    public static function tryFromAny(mixed $input, Currency $currency): ?self
    {
        if ($input instanceof self) {
            return $input->currency()->isSameCurrency($currency) ? $input : null;
        }

        if ($input instanceof Decimal) {
            $quantized = $input->quantize($currency->scale(), RoundingMode::HALF_UP);

            return new self($quantized, $currency);
        }

        if (is_int($input)) {
            return new self(Decimal::fromMinor($input, $currency->scale()), $currency);
        }

        if (is_string($input)) {
            try {
                $decimal = Decimal::fromCanonicalString($input);
            } catch (\Throwable) {
                return null;
            }

            $quantized = $decimal->quantize($currency->scale(), RoundingMode::HALF_UP);

            return new self($quantized, $currency);
        }

        return null;
    }

    /**
     * Install (or replace) the process-wide default registry that
     * resolves currency codes passed to static factories. The
     * registry is normally wired by the Symfony Bundle container at
     * boot; tests install a hand-rolled registry inline.
     */
    public static function setDefaultRegistry(CurrencyRegistryInterface $registry): void
    {
        MoneyRegistry::setDefault($registry);
    }

    public function amount(): Decimal
    {
        return $this->amount;
    }

    public function currency(): Currency
    {
        return $this->currency;
    }

    public function minorUnits(): int
    {
        return $this->amount->minor();
    }

    public function canonicalString(): string
    {
        return $this->amount->canonicalString();
    }

    public function plus(MoneyInterface $other): self
    {
        $this->assertSameCurrency($other);

        return new self($this->amount->plus($other->amount()), $this->currency);
    }

    public function minus(MoneyInterface $other): self
    {
        $this->assertSameCurrency($other);

        return new self($this->amount->minus($other->amount()), $this->currency);
    }

    public function multipliedBy(string|int $multiplier): self
    {
        // Treat the scalar as a value at the receiver's currency scale
        // so that the multiplication is scale-consistent regardless of
        // the scalar's stringified form (e.g. "4" or "0.5").
        $multiplierDec = Decimal::of((string) $multiplier, $this->currency->scale());
        $product = $this->amount->multipliedBy($multiplierDec);
        $quantized = $product->quantize($this->currency->scale(), RoundingMode::HALF_UP);

        return new self($quantized, $this->currency);
    }

    public function dividedBy(string|int $divisor): self
    {
        // Treat the scalar as a value at the receiver's currency scale
        // so that "1 BTC / 4" is 0.25 BTC, not 25000000 BTC. Without
        // the alignment, the divisor's scale (0) is not promoted to
        // the dividend's scale (8) before bcdiv and the quotient
        // drifts by orders of magnitude.
        $divisorDec = Decimal::of((string) $divisor, $this->currency->scale());
        if ($divisorDec->isZero()) {
            throw new DivisionByZeroException(sprintf(
                'Cannot divide %s by zero.',
                $this->canonicalString(),
            ));
        }

        $quotient = $this->amount->dividedBy($divisorDec);
        $quantized = $quotient->quantize($this->currency->scale(), RoundingMode::HALF_UP);

        return new self($quantized, $this->currency);
    }

    public function mod(MoneyInterface $other): self
    {
        $this->assertSameCurrency($other);

        if ($other->isZero()) {
            throw new DivisionByZeroException(sprintf(
                'Cannot compute modulo of %s by zero.',
                $this->canonicalString(),
            ));
        }

        $quotient = $this->amount->dividedBy($other->amount());
        $truncated = $quotient->quantize(0, RoundingMode::DOWN);
        $product = $other->amount()->multipliedBy($truncated);
        $remainder = $this->amount->minus($product);

        return new self($remainder, $this->currency);
    }

    public function negated(): self
    {
        if ($this->amount->isZero()) {
            return $this;
        }

        return new self($this->amount->negated(), $this->currency);
    }

    public function abs(): self
    {
        if ($this->amount->isPositive()) {
            return $this;
        }

        return new self($this->amount->abs(), $this->currency);
    }

    public function compare(MoneyInterface $other, ?ExchangeRateProviderInterface $provider = null): int
    {
        if ($this->currency->isSameCurrency($other->currency())) {
            return $this->amount->compare($other->amount());
        }

        if ($provider === null) {
            $this->assertSameCurrency($other);
        }

        // PHPStan cannot narrow ?T to T after a `=== null` check
        // on a method parameter, so we bind to a local variable
        // with an explicit non-nullable type assertion.
        assert($provider !== null);
        $providerRef = $provider;

        $converted = $other->convert($this->currency, $providerRef, null);

        return $this->amount->compare($converted->amount());
    }

    public function isZero(): bool
    {
        return $this->amount->isZero();
    }

    public function isPositive(): bool
    {
        return $this->amount->isPositive();
    }

    public function isNegative(): bool
    {
        return $this->amount->isNegative();
    }

    public function equals(MoneyInterface $other): bool
    {
        return $this->currency->isSameCurrency($other->currency())
            && $this->amount->compare($other->amount()) === 0;
    }

    /**
     * Largest-remainder allocation of the integer minor-unit total
     * across `$parts` shares.
     *
     * The receiver's minor total is split into `floor(abs/parts)`
     * baseline shares plus a residual that fits in `[0, parts)`.
     * Baseline shares are written in receiver-sign form, then the
     * first `residual` indices receive one additional unit in the
     * receiver's sign direction. Ties (negative residual) are
     * resolved deterministically by lower index: the first
     * `residual` indices always carry the extra unit. The list is
     * sorted by construction index so `array_sum` and an explicit
     * reduce produce the original value.
     *
     * @return list<self>
     */
    public function allocate(int $parts): array
    {
        if ($parts < 1) {
            throw new InvalidArgumentException(sprintf(
                'Allocation parts must be at least 1, got %d.',
                $parts,
            ));
        }

        $totalMinor = $this->amount->minor();
        $sign = $totalMinor < 0 ? -1 : 1;
        $absTotal = abs($totalMinor);
        $base = intdiv($absTotal, $parts);
        $residual = $absTotal - $base * $parts;

        $shareMinor = array_fill(0, $parts, $base * $sign);
        for ($i = 0; $i < $residual; $i++) {
            $shareMinor[$i] += $sign;
        }

        $result = [];
        foreach ($shareMinor as $minor) {
            $result[] = self::fromMinor($minor, $this->currency);
        }

        return $result;
    }

    public function convert(
        Currency $target,
        ExchangeRateProviderInterface $provider,
        ?DateTimeImmutable $at = null,
    ): self
    {
        if ($this->currency->isSameCurrency($target)) {
            throw new CurrencyMismatchException(
                sprintf(
                    'Cannot convert from %s to %s: source and target carry the same code.',
                    $this->currency->code(),
                    $target->code(),
                ),
                ['code_from' => $this->currency->code(), 'code_to' => $target->code()],
            );
        }

        $at ??= new DateTimeImmutable();
        $rate = $provider->getRate($this->currency, $target, $at);
        if ($rate === null) {
            throw new ExchangeRateUnavailableException(
                sprintf(
                    'No exchange rate from %s to %s at %s.',
                    $this->currency->code(),
                    $target->code(),
                    $at->format(DATE_ATOM),
                ),
                [
                    'from' => $this->currency->code(),
                    'to' => $target->code(),
                    'as_of' => $at->format(DATE_ATOM),
                    'source' => $provider::class,
                ],
            );
        }

        $rateScaled = $rate->quantize(self::RATE_SCALE, RoundingMode::HALF_UP);
        $converted = $this->amount->multipliedBy($rateScaled);
        $quantized = $converted->quantize($target->scale(), RoundingMode::HALF_UP);

        return new self($quantized, $target);
    }

    /**
     * Same as {@see self::convert()} but returns a
     * {@see \Elrise\Finance\Bundle\Money\ValueObject\ConversionResult}
     * carrying the rate string, the provider's logical `source`,
     * and the sampling `at` timestamp. Useful for audit and
     * observability consumers that need provenance metadata.
     */
    public function convertWithMetadata(
        Currency $target,
        ExchangeRateProviderInterface $provider,
        ?DateTimeImmutable $at = null,
    ): \Elrise\Finance\Bundle\Money\ValueObject\ConversionResult
    {
        $effectiveAt = $at ?? new DateTimeImmutable();
        $metadata = $provider->rateWithMetadata($this->currency, $target, $effectiveAt);
        $money = $this->convert($target, $provider, $effectiveAt);

        return new \Elrise\Finance\Bundle\Money\ValueObject\ConversionResult($this, $money, $metadata->rate(), $metadata->source(), $metadata->at());
    }

    public function format(?string $locale = null): string
    {
        unset($locale);

        return $this->canonicalString() . ' ' . $this->currency->code();
    }

    /**
     * Render `$symbol` followed by `$value` verbatim. The bundle does not
     * look up symbols internally; hosts pass them in per-locale at the UI edge.
     *
     * @param string $value     Pre-formatted decimal string the caller wants to display.
     * @param int    $precision Display precision hint (declared per spec; not used internally).
     * @param string $symbol    Display symbol (e.g. '$', '€', '₿'). Inserted verbatim.
     */
    public function beautify(string $value, int $precision, string $symbol): string
    {
        unset($precision);

        return $symbol . ' ' . $value;
    }

    /**
     * @return array{amount: string, currency: string}
     */
    public function jsonSerialize(): array
    {
        return [
            'amount' => $this->canonicalString(),
            'currency' => $this->currency->code(),
        ];
    }

    /**
     * @throws CurrencyMismatchException when `$other` carries a different currency code
     */
    private function assertSameCurrency(MoneyInterface $other): void
    {
        if (!$this->currency->isSameCurrency($other->currency())) {
            throw new CurrencyMismatchException(
                sprintf(
                    'Currency mismatch: %s vs %s.',
                    $this->currency->code(),
                    $other->currency()->code(),
                ),
                ['code_from' => $this->currency->code(), 'code_to' => $other->currency()->code()],
            );
        }
    }

    private static function resolveCurrency(Currency|string $currency): Currency
    {
        if ($currency instanceof Currency) {
            return $currency;
        }

        $registry = MoneyRegistry::getDefault();
        if ($registry === null) {
            throw new UnknownCurrencyException(
                sprintf(
                    'No default currency registry configured; cannot resolve code "%s". Call Money::setDefaultRegistry() first.',
                    $currency,
                ),
                ['code' => strtoupper(trim($currency))],
            );
        }

        return $registry->get($currency);
    }
}
