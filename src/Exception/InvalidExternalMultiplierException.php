<?php

declare(strict_types=1);

namespace Elrise\Finance\Bundle\Money\Exception;

use Throwable;

/**
 * Raised when a multiplicative factor supplied by the host application
 * (rate provider, conversion policy, allocation override) cannot be
 * applied because the value is structurally invalid.
 *
 * Codes:
 *  - `ZERO` — multiplier is exactly zero (would zero out the target
 *    amount silently);
 *  - `NEGATIVE` — multiplier is negative (would invert the direction
 *    of the conversion);
 *  - `OVERFLOW` — multiplier magnitude exceeds the engine's working
 *    precision.
 *
 * The structured context carries the rejected `external_multiplier`
 * (string form, never a raw float) and the `currency` for which the
 * multiplier was rejected, so log aggregators can correlate provider
 * misbehaviour with the affected pair.
 */
final class InvalidExternalMultiplierException extends DomainException
{
    public const CODE_ZERO = 'ZERO';
    public const CODE_NEGATIVE = 'NEGATIVE';
    public const CODE_OVERFLOW = 'OVERFLOW';

    private string $errorCode;

    /**
     * @param array<string, mixed> $context
     */
    public function __construct(
        string $message,
        array $context = [],
        string $errorCode = self::CODE_ZERO,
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
