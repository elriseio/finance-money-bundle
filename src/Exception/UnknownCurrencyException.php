<?php

declare(strict_types=1);

namespace Elrise\Finance\Bundle\Money\Exception;

use Throwable;

/**
 * Raised when a currency lookup misses the curated catalogue and the
 * host application has not registered the code through the registry.
 *
 * The structured context carries the requested `code` and the
 * `catalogue_version` of the registry that was asked. The
 * `catalogue_version` lets logs distinguish "code added later in a
 * newer catalogue" from "code never declared anywhere".
 */
final class UnknownCurrencyException extends DomainException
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
        return 'NOT_FOUND';
    }
}
