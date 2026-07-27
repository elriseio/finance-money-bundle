<?php

declare(strict_types=1);

namespace Elrise\Finance\Bundle\Money\Exception;

use Throwable;

/**
 * Raised when a converted or scaled amount cannot be represented as an
 * integer minor-unit count in the target currency.
 *
 * The bundle exposes the canonical amount as a decimal string; the
 * integer minor-unit accessor (`Decimal::minor()`, `Money::minorUnits()`)
 * can fail when the amount carries fractional units that do not fit in
 * the host application's 64-bit integer range.
 *
 * The structured context carries the `currency` and the
 * `attempted_minor` value (string form, never a raw int) so log
 * aggregators can correlate overflow with the affected pair without
 * exposing the raw amount.
 */
final class FundConversionOverflowException extends DomainException
{
    public const CODE_INT_OVERFLOW = 'INT_OVERFLOW';

    /**
     * @param array<string, mixed> $context
     */
    public function __construct(string $message, array $context = [], ?Throwable $previous = null)
    {
        parent::__construct($message, $context, $previous);
    }

    public function errorCode(): string
    {
        return self::CODE_INT_OVERFLOW;
    }
}
