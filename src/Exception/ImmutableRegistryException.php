<?php

declare(strict_types=1);

namespace Elrise\Finance\Bundle\Money\Exception;

use Throwable;

/**
 * Raised when a caller invokes `register` on an immutable
 * `CurrencyRegistry`. The single-code taxonomy ships a fixed
 * `IMMUTABLE` code; callers that need to enrich the context should
 * chain `withContext()` rather than passing it through the
 * constructor.
 */
final class ImmutableRegistryException extends DomainException
{
    /**
     * @param array<string, mixed> $context
     */
    public function __construct(string $message, array $context = [], ?Throwable $previous = null)
    {
        parent::__construct($message, $context, $previous);
    }

    public function errorCode(): string
    {
        return 'IMMUTABLE';
    }
}
