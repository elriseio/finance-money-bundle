<?php

declare(strict_types=1);

namespace Elrise\Finance\Bundle\Money\Exception;

use Throwable;

/**
 * Raised when an arithmetic, comparison, or allocation operation is
 * attempted between two `Money` instances that carry different
 * currencies.
 *
 * The structured context carries the source and target codes so log
 * aggregators can filter by currency pair without parsing the message.
 */
final class CurrencyMismatchException extends DomainException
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
        return 'MISMATCH';
    }
}
