<?php

declare(strict_types=1);

namespace Elrise\Finance\Bundle\Money\Currency;

use Elrise\Finance\Bundle\Money\Contract\CurrencyInterface;
use InvalidArgumentException;

/**
 * Immutable currency value object.
 *
 * Codes are upper-cased on construction; equality is identity by
 * `code()`. The bundle rejects lower-case or mixed-case codes so
 * that registries keyed by upper-case code stay consistent across
 * hot-path callers.
 */
final readonly class Currency implements CurrencyInterface
{
    private function __construct(
        private string $code,
        private ?string $numericCode,
        private int $scale,
        private CurrencyType $type,
        private string $symbol,
        private string $name,
    )
    {
    }

    /**
     * Build a currency for an ISO-4217 fiat entry.
     *
     * @param string      $alpha3      ISO-4217 alpha-3 code (3 chars, ASCII).
     * @param string|null $numericCode ISO-4217 numeric code (3 digits, ASCII).
     * @param string|null $symbol      Consumer-supplied display symbol; defaults to `$alpha3`. The bundle does not ship canonical symbols — consumers register their own per-locale symbols at the UI edge.
     * @param string|null $name        English name; defaults to `$alpha3`.
     */
    public static function iso(
        string $alpha3,
        ?string $numericCode = null,
        ?string $symbol = null,
        ?string $name = null,
    ): self
    {
        $alpha3 = self::normalizeCode($alpha3);
        self::assertIsoAlpha3($alpha3);

        if ($numericCode !== null) {
            self::assertIsoNumeric3($numericCode);
        }

        return new self(
            $alpha3,
            $numericCode,
            self::assertScale(0, 'Fiat'),
            CurrencyType::Fiat,
            $symbol ?? $alpha3,
            $name ?? $alpha3,
        );
    }

    /**
     * Build a currency for a crypto entry. Scale defaults to 0
     * (integer units) when not specified; most production crypto
     * codes override this with the chain-specific scale.
     *
     * @param string      $code  Canonical token code.
     * @param int         $scale Number of fractional digits (0-18).
     * @param string|null $symbol Consumer-supplied display symbol; defaults to `$code`. The bundle does not ship canonical symbols — consumers register their own per-locale symbols at the UI edge.
     * @param string|null $name  English name; defaults to `$code`.
     */
    public static function crypto(
        string $code,
        int $scale = 0,
        ?string $symbol = null,
        ?string $name = null,
    ): self
    {
        $code = self::normalizeCode($code);
        self::assertCryptoCode($code);

        return new self(
            $code,
            null,
            self::assertScale($scale, 'Crypto'),
            CurrencyType::Crypto,
            $symbol ?? $code,
            $name ?? $code,
        );
    }

    /**
     * Build a currency for a host-application-defined code.
     * `Custom` codes cover loyalty points, in-game credits, and
     * any other non-ISO and non-crypto unit of value the host
     * application wants to track.
     *
     * @param string      $code  Canonical custom code.
     * @param int         $scale Number of fractional digits (0-18).
     * @param string|null $symbol Consumer-supplied display symbol; defaults to `$code`. The bundle does not ship canonical symbols — consumers register their own per-locale symbols at the UI edge.
     * @param string|null $name  English name; defaults to `$code`.
     */
    public static function custom(
        string $code,
        int $scale = 0,
        ?string $symbol = null,
        ?string $name = null,
    ): self
    {
        $code = self::normalizeCode($code);
        self::assertCustomCode($code);

        return new self(
            $code,
            null,
            self::assertScale($scale, 'Custom'),
            CurrencyType::Custom,
            $symbol ?? $code,
            $name ?? $code,
        );
    }

    public function code(): string
    {
        return $this->code;
    }

    public function numericCode(): ?string
    {
        return $this->numericCode;
    }

    public function scale(): int
    {
        return $this->scale;
    }

    public function type(): CurrencyType
    {
        return $this->type;
    }

    public function symbol(): string
    {
        return $this->symbol;
    }

    public function name(): string
    {
        return $this->name;
    }

    public function isSameCurrency(CurrencyInterface $other): bool
    {
        return $this->code === $other->code();
    }

    private static function normalizeCode(string $code): string
    {
        $code = strtoupper(trim($code));
        if ($code === '') {
            throw new InvalidArgumentException('Currency code must not be empty.');
        }

        if (!self::isAsciiAlphaNumeric($code)) {
            throw new InvalidArgumentException(sprintf(
                'Currency code "%s" must contain only ASCII letters and digits.',
                $code,
            ));
        }

        return $code;
    }

    private static function assertIsoAlpha3(string $code): void
    {
        if (strlen($code) !== 3 || !ctype_alpha($code)) {
            throw new InvalidArgumentException(sprintf(
                'ISO-4217 alpha-3 code must be exactly three ASCII letters, got "%s".',
                $code,
            ));
        }
    }

    private static function assertIsoNumeric3(string $code): void
    {
        if (strlen($code) !== 3 || !ctype_digit($code)) {
            throw new InvalidArgumentException(sprintf(
                'ISO-4217 numeric code must be exactly three ASCII digits, got "%s".',
                $code,
            ));
        }
    }

    private static function assertCryptoCode(string $code): void
    {
        $len = strlen($code);
        if ($len < 3 || $len > 12) {
            throw new InvalidArgumentException(sprintf(
                'Crypto code length must be between 3 and 12 ASCII characters, got %d for "%s".',
                $len,
                $code,
            ));
        }
    }

    private static function assertCustomCode(string $code): void
    {
        $len = strlen($code);
        if ($len < 3 || $len > 12) {
            throw new InvalidArgumentException(sprintf(
                'Custom code length must be between 3 and 12 ASCII characters, got %d for "%s".',
                $len,
                $code,
            ));
        }
    }

    private static function assertScale(int $scale, string $kind): int
    {
        if ($scale < 0 || $scale > 18) {
            throw new InvalidArgumentException(sprintf(
                '%s currency scale must be between 0 and 18 inclusive, got %d.',
                $kind,
                $scale,
            ));
        }

        return $scale;
    }

    private static function isAsciiAlphaNumeric(string $code): bool
    {
        $len = strlen($code);
        for ($i = 0; $i < $len; $i++) {
            $ord = ord($code[$i]);
            if (
                !(($ord >= 0x30 && $ord <= 0x39)
                || ($ord >= 0x41 && $ord <= 0x5A)
                || ($ord >= 0x61 && $ord <= 0x7A))
            ) {
                return false;
            }
        }

        return true;
    }
}
