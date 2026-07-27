<?php

declare(strict_types=1);

namespace Elrise\Finance\Bundle\Money\Exception;

use RuntimeException;
use Throwable;

/**
 * Raised when a `Money::convert()` call cannot obtain an exchange
 * rate from the supplied `ExchangeRateProviderInterface` for the
 * requested currency pair and timestamp.
 *
 * The structured context carries the source and target codes, the
 * requested timestamp, the age of the rate (when the provider can
 * compute it), and the provider's source identifier so log
 * aggregators can correlate rate outages with upstream incidents.
 *
 * Extends `\RuntimeException` directly: the canonical
 * `DomainException` base lands in DE-005 and will refactor this
 * hierarchy to add the `withContext()` chainable update; the v1
 * surface is the constructor + `context()` only.
 */
final class ExchangeRateUnavailableException extends RuntimeException
{
    /**
     * @param array<string, mixed> $context
     */
    public function __construct(string $message, private readonly array $context = [], ?Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }

    public function errorCode(): string
    {
        return 'MISSING';
    }

    /**
     * @return array<string, mixed>
     */
    public function context(): array
    {
        return $this->context;
    }
}
