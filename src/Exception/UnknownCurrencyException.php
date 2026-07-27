<?php

declare(strict_types=1);

namespace Elrise\Finance\Bundle\Money\Exception;

use RuntimeException;
use Throwable;

/**
 * Raised when a currency lookup misses the curated catalogue and the
 * host application has not registered the code through the registry.
 *
 * The structured context carries the requested `code` and the
 * `catalogue_version` of the registry that was asked. The
 * `catalogue_version` lets logs distinguish "code added later in a
 * newer catalogue" from "code never declared anywhere".
 *
 * Extends `\RuntimeException` directly: the canonical
 * `DomainException` base lands in DE-005 and will refactor this
 * hierarchy to add the `withContext()` chainable update; the v1
 * surface is the constructor + `context()` only.
 */
final class UnknownCurrencyException extends RuntimeException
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
        return 'NOT_FOUND';
    }

    /**
     * @return array<string, mixed>
     */
    public function context(): array
    {
        return $this->context;
    }
}
