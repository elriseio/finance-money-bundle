<?php

declare(strict_types=1);

namespace Elrise\Finance\Bundle\Money\Decimal;

use Elrise\Finance\Bundle\Money\Exception\DivisionByZeroException;
use Elrise\Finance\Bundle\Money\Exception\InvalidAmountException;
use Elrise\Finance\Bundle\Money\Exception\MathScaleException;

/**
 * Immutable decimal value type.
 *
 * Internal state: a signed integer (minor) and a non-negative integer
 * (scale). Arithmetic and quantize operations are delegated to the
 * BCMath-only {@see Math} facade. No public method returns a PHP
 * float; only `string` (canonical) and `int` (minor units) are
 * exposed.
 */
final readonly class Decimal
{
    private function __construct(
        private string $minor,
        private int $scale,
    )
    {
    }

    public static function of(string|int $value, int $scale): self
    {
        self::assertNonNegativeScale($scale);

        $stringValue = self::normalizeInput($value, $scale);
        $effectiveScale = max(Math::scaleOf($stringValue), $scale);
        $minor = self::toMinorString($stringValue, $effectiveScale);

        return new self($minor, $effectiveScale);
    }

    public static function zero(int $scale = 0): self
    {
        return new self('0', $scale);
    }

    public static function fromMinor(int $minor, int $scale): self
    {
        self::assertNonNegativeScale($scale);

        return new self((string) $minor, $scale);
    }

    public static function fromCanonicalString(string $value): self
    {
        $value = self::normalizeCanonicalString($value);
        $scale = Math::scaleOf($value);
        $minor = self::toMinorString($value, $scale);

        return new self($minor, $scale);
    }

    /**
     * @template T of string|int|float|self|null
     *
     * @param T $input
     *
     * @return self|null returns null on any invalid input; never throws
     */
    public static function tryFromAny(mixed $input): ?self
    {
        if ($input instanceof self) {
            return $input;
        }

        if (is_int($input)) {
            try {
                return self::fromCanonicalString((string) $input);
            } catch (InvalidAmountException | DivisionByZeroException) {
                return null;
            }
        }

        if (is_string($input)) {
            try {
                return self::fromCanonicalString($input);
            } catch (InvalidAmountException | DivisionByZeroException) {
                return null;
            }
        }

        return null;
    }

    public function plus(self $other): self
    {
        $scale = max($this->scale, $other->scale);
        $left = self::alignMinorString($this->minor, $this->scale, $scale);
        $right = self::alignMinorString($other->minor, $other->scale, $scale);
        $result = Math::add($left, $right, 0);

        return new self($result, $scale);
    }

    public function minus(self $other): self
    {
        $scale = max($this->scale, $other->scale);
        $left = self::alignMinorString($this->minor, $this->scale, $scale);
        $right = self::alignMinorString($other->minor, $other->scale, $scale);
        $result = Math::sub($left, $right, 0);

        return new self($result, $scale);
    }

    public function multipliedBy(self $other): self
    {
        $scale = $this->scale + $other->scale;
        $result = Math::mul($this->minor, $other->minor, 0);

        return new self($result, $scale);
    }

    public function dividedBy(self $other): self
    {
        if (Math::isZeroString($other->minor)) {
            throw new DivisionByZeroException('Cannot divide by zero.');
        }

        $scale = $this->scale;
        $result = Math::div($this->minor, $other->minor, $scale);
        $newMinor = self::toMinorString($result, $scale);

        return new self($newMinor, $scale);
    }

    public function negated(): self
    {
        if (Math::isZeroString($this->minor)) {
            return $this;
        }

        $negated = Math::isNegativeString($this->minor) ? substr($this->minor, 1) : '-' . $this->minor;

        return new self($negated, $this->scale);
    }

    public function abs(): self
    {
        if (!Math::isNegativeString($this->minor)) {
            return $this;
        }

        return new self(substr($this->minor, 1), $this->scale);
    }

    /**
     * @return int -1, 0, 1
     */
    public function compare(self $other): int
    {
        if ($this->scale === $other->scale) {
            return Math::cmp($this->minor, $other->minor);
        }

        $scale = max($this->scale, $other->scale);
        $left = self::alignMinorString($this->minor, $this->scale, $scale);
        $right = self::alignMinorString($other->minor, $other->scale, $scale);

        return Math::cmp($left, $right);
    }

    /**
     * Rescale to a new scale using the given rounding mode.
     */
    public function quantize(int $newScale, RoundingMode $mode): self
    {
        self::assertNonNegativeScale($newScale);

        $canonical = $this->canonicalString();
        $currentScale = Math::scaleOf($canonical);
        if ($currentScale === $newScale) {
            return $this;
        }

        $quantized = Math::quantize($canonical, $newScale, $mode);
        $newMinor = self::toMinorString($quantized, $newScale);

        return new self($newMinor, $newScale);
    }

    /**
     * Alias of {@see quantize}; explicit and readonly-friendly.
     */
    public function withScale(int $newScale, RoundingMode $mode): self
    {
        return $this->quantize($newScale, $mode);
    }

    public function minor(): int
    {
        if (Math::isNegativeString($this->minor)) {
            return -((int) substr($this->minor, 1));
        }

        return (int) $this->minor;
    }

    public function scale(): int
    {
        return $this->scale;
    }

    public function canonicalString(): string
    {
        if ($this->scale === 0) {
            return $this->minor;
        }

        $neg = Math::isNegativeString($this->minor);
        $unsigned = $neg ? substr($this->minor, 1) : $this->minor;
        $padded = str_pad($unsigned, $this->scale + 1, '0', STR_PAD_LEFT);
        $intPart = substr($padded, 0, -$this->scale);
        $fracPart = substr($padded, -$this->scale);

        $intPart = ltrim($intPart, '0');
        if ($intPart === '') {
            $intPart = '0';
        }

        return ($neg ? '-' : '') . $intPart . '.' . $fracPart;
    }

    public function isZero(): bool
    {
        return Math::isZeroString($this->minor);
    }

    public function isPositive(): bool
    {
        return !Math::isZeroString($this->minor) && !Math::isNegativeString($this->minor);
    }

    public function isNegative(): bool
    {
        return Math::isNegativeString($this->minor) && !Math::isZeroString($this->minor);
    }

    private static function normalizeInput(string|int $value, int $scale): string
    {
        if (is_int($value)) {
            return self::intToCanonicalString($value, $scale);
        }

        return self::normalizeCanonicalString($value);
    }

    private static function intToCanonicalString(int $value, int $scale): string
    {
        if ($scale === 0) {
            return (string) $value;
        }

        $neg = $value < 0;
        $abs = $neg ? -$value : $value;
        $intPart = (string) $abs;
        $fracPart = str_repeat('0', $scale);

        return ($neg ? '-' : '') . $intPart . '.' . $fracPart;
    }

    private static function normalizeCanonicalString(string $value): string
    {
        $value = trim($value);
        if ($value === '') {
            throw new InvalidAmountException(
                'Decimal string is empty.',
                ['input_type' => 'canonical_string', 'value_hash' => hash('sha256', $value)],
                InvalidAmountException::CODE_EMPTY,
            );
        }

        $lower = strtolower($value);
        if ($lower === 'nan' || $lower === 'inf' || $lower === '-inf' || $lower === '+inf') {
            throw new InvalidAmountException(
                sprintf('Decimal string %s is not finite.', $value),
                ['input_type' => 'canonical_string', 'value_hash' => hash('sha256', $value)],
                InvalidAmountException::CODE_NON_NUMERIC,
            );
        }

        if (str_contains($value, 'e') || str_contains($value, 'E')) {
            throw new InvalidAmountException(
                'Scientific notation is not supported in the canonical string.',
                ['input_type' => 'canonical_string', 'value_hash' => hash('sha256', $value)],
                InvalidAmountException::CODE_NON_NUMERIC,
            );
        }

        if (str_contains($value, ',')) {
            $value = str_replace(',', '.', $value);
        }

        $neg = false;
        if ($value !== '' && ($value[0] === '-' || $value[0] === '+')) {
            $neg = $value[0] === '-';
            $value = substr($value, 1);
        }

        if ($value === '' || !self::isDigitsAndOptionalDot($value)) {
            throw new InvalidAmountException(
                sprintf('Decimal string "%s" is not numeric.', $value),
                ['input_type' => 'canonical_string', 'value_hash' => hash('sha256', $value)],
                InvalidAmountException::CODE_NON_NUMERIC,
            );
        }

        if (substr_count($value, '.') > 1) {
            throw new InvalidAmountException(
                sprintf('Decimal string "%s" has multiple decimal points.', $value),
                ['input_type' => 'canonical_string', 'value_hash' => hash('sha256', $value)],
                InvalidAmountException::CODE_NON_NUMERIC,
            );
        }

        $intPart = $value;
        $fracPart = '';
        $dot = strpos($value, '.');
        if ($dot !== false) {
            $intPart = substr($value, 0, $dot);
            $fracPart = substr($value, $dot + 1);
        }

        $intPart = ltrim($intPart, '0');
        if ($intPart === '' && $fracPart === '') {
            return '0';
        }
        if ($intPart === '') {
            $intPart = '0';
        }

        $canonical = $fracPart === '' ? $intPart : $intPart . '.' . $fracPart;

        return $neg && $canonical !== '0' ? '-' . $canonical : $canonical;
    }

    private static function isDigitsAndOptionalDot(string $value): bool
    {
        $len = strlen($value);
        $dotSeen = false;
        for ($i = 0; $i < $len; $i++) {
            $c = $value[$i];
            if ($c === '.') {
                if ($dotSeen) {
                    return false;
                }
                $dotSeen = true;
                continue;
            }
            if ($c < '0' || $c > '9') {
                return false;
            }
        }

        return true;
    }

    private static function toMinorString(string $canonical, int $scale): string
    {
        $currentScale = Math::scaleOf($canonical);
        if ($currentScale > $scale) {
            throw new InvalidAmountException(
                sprintf(
                    'Value "%s" at scale %d carries more precision than the requested scale %d.',
                    $canonical,
                    $currentScale,
                    $scale,
                ),
                ['input_type' => 'canonical_string', 'value_hash' => hash('sha256', $canonical)],
                InvalidAmountException::CODE_SCALE_OVERFLOW,
            );
        }

        if ($currentScale === $scale) {
            $dot = strpos($canonical, '.');
            if ($dot === false) {
                return $canonical;
            }

            return str_replace('.', '', $canonical);
        }

        $diff = $scale - $currentScale;
        $canonical = str_replace('.', '', $canonical);
        $canonical = str_pad($canonical, strlen($canonical) + $diff, '0');

        return $canonical;
    }

    private static function alignMinorString(string $minor, int $fromScale, int $toScale): string
    {
        if ($fromScale === $toScale) {
            return $minor;
        }

        if ($fromScale < $toScale) {
            return str_pad($minor, strlen($minor) + ($toScale - $fromScale), '0');
        }

        $diff = $fromScale - $toScale;
        $sign = '';
        $unsigned = $minor;
        if ($unsigned !== '' && $unsigned[0] === '-') {
            $sign = '-';
            $unsigned = substr($unsigned, 1);
        }

        $truncated = substr($unsigned, 0, strlen($unsigned) - $diff);

        return $sign . $truncated;
    }

    private static function assertNonNegativeScale(int $scale): void
    {
        if ($scale < 0) {
            throw new MathScaleException(
                sprintf('Scale must be >= 0, got %d.', $scale),
                ['scale_from' => $scale, 'scale_to' => 0],
                MathScaleException::CODE_NEGATIVE_SCALE,
            );
        }
    }
}
