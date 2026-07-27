<?php

declare(strict_types=1);

namespace Elrise\Finance\Bundle\Money\Exception;

use Throwable;

/**
 * Raised when an amount value fails to parse into a canonical decimal
 * representation, when the canonical value overflows the engine's
 * working precision, or when the requested scale does not match the
 * input's intrinsic precision.
 *
 * The bundle never logs raw input values: the structured context
 * carries an `input_type` discriminator and a `value_hash` (SHA-256 of
 * the raw input) so log aggregators can correlate failed conversions
 * without retaining amounts.
 *
 * Codes:
 *  - `MALFORMED` — input shape is not parseable as a canonical decimal;
 *  - `OVERFLOW` — input magnitude exceeds the engine's working precision;
 *  - `EMPTY` — input is empty or whitespace-only;
 *  - `NON_NUMERIC` — input contains characters that are not digits or a
 *    single decimal point;
 *  - `SCALE_OVERFLOW` — input carries more fractional digits than the
 *    requested currency scale can hold.
 */
final class InvalidAmountException extends DomainException
{
    public const CODE_MALFORMED = 'MALFORMED';
    public const CODE_OVERFLOW = 'OVERFLOW';
    public const CODE_EMPTY = 'EMPTY';
    public const CODE_NON_NUMERIC = 'NON_NUMERIC';
    public const CODE_SCALE_OVERFLOW = 'SCALE_OVERFLOW';

    private string $errorCode;

    /**
     * @param array<string, mixed> $context
     */
    public function __construct(
        string $message,
        array $context = [],
        string $errorCode = self::CODE_MALFORMED,
        ?Throwable $previous = null,
    )
    {
        parent::__construct($message, $context, $previous);
        $this->errorCode = $errorCode;
    }

    public function errorCode(): string
    {
        return $this->errorCode;
    }
}
