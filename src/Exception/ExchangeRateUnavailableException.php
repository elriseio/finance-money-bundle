<?php

declare(strict_types=1);

namespace Elrise\Finance\Bundle\Money\Exception;

use Throwable;

/**
 * Raised when a `Money::convert()` call cannot obtain an exchange rate
 * from the supplied `ExchangeRateProviderInterface` for the requested
 * currency pair and timestamp.
 *
 * Three stable codes cover the canonical provider failure modes:
 *  - `MISSING` — provider returned `null` for the requested pair;
 *  - `UNSUPPORTED_PAIR` — provider explicitly rejects the pair;
 *  - `STALE` — provider returned a rate older than the host application's
 *    accepted freshness window.
 *
 * The structured context carries the source and target codes, the
 * requested timestamp, the age of the rate (when the provider can
 * compute it), and the provider's source identifier so log
 * aggregators can correlate rate outages with upstream incidents.
 */
final class ExchangeRateUnavailableException extends DomainException
{
    public const CODE_MISSING = 'MISSING';
    public const CODE_UNSUPPORTED_PAIR = 'UNSUPPORTED_PAIR';
    public const CODE_STALE = 'STALE';

    private string $errorCode;

    /**
     * @param array<string, mixed> $context
     */
    public function __construct(
        string $message,
        array $context = [],
        string $errorCode = self::CODE_MISSING,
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
