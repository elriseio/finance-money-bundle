<?php

declare(strict_types=1);

namespace Elrise\Finance\Bundle\Money\Exception;

use RuntimeException;
use Throwable;

/**
 * Raised when a caller invokes `register` on an immutable
 * `CurrencyRegistry`. The immutable registry is the default
 * shipped by the bundle; mutable instances are obtained through
 * `CurrencyRegistry::mutable()`.
 *
 * The structured context carries the `code` that the caller
 * attempted to register so log aggregators can filter by code
 * without parsing the message.
 *
 * Extends `\RuntimeException` directly: the canonical
 * `DomainException` base lands in DE-005 and will refactor this
 * hierarchy to add the `withContext()` chainable update; the v1
 * surface is the constructor + `context()` only.
 */
final class ImmutableRegistryException extends RuntimeException
{
    /**
     * @param array<string, mixed> $context
     */
    public function __construct(string $message, private readonly array $context = [], ?Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }

    /**
     * Stable string code. `getCode()` is reserved by `\Throwable`
     * (returns `int`) and is not the right surface for a domain
     * code; this method is the canonical accessor.
     */
    public function errorCode(): string
    {
        return 'IMMUTABLE';
    }

    /**
     * @return array<string, mixed>
     */
    public function context(): array
    {
        return $this->context;
    }
}
