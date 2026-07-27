<?php

declare(strict_types=1);

namespace Elrise\Finance\Bundle\Money\Exception;

use RuntimeException;
use Throwable;

/**
 * Raised when an arithmetic, comparison, or allocation operation is
 * attempted between two `Money` instances that carry different
 * currencies.
 *
 * The structured context carries the source and target codes so log
 * aggregators can filter by currency pair without parsing the
 * message.
 *
 * Extends `\RuntimeException` directly: the canonical
 * `DomainException` base lands in DE-005 and will refactor this
 * hierarchy to add the `withContext()` chainable update; the v1
 * surface is the constructor + `context()` only.
 */
final class CurrencyMismatchException extends RuntimeException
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
        return 'MISMATCH';
    }

    /**
     * @return array<string, mixed>
     */
    public function context(): array
    {
        return $this->context;
    }
}
