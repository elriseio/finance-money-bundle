<?php

declare(strict_types=1);

namespace Elrise\Finance\Bundle\Money\Exception;

use DomainException as SplDomainException;
use Throwable;

/**
 * Placeholder for the bundle's domain exception class.
 *
 * The full taxonomy (codes, sub-types, RFC 7807 problem-details
 * payload, log/audit surface) is owned by DE-005. Until DE-005 lands
 * the bundle uses this thin wrapper that:
 *   - extends the SPL {@see \DomainException};
 *   - accepts a string error code in the constructor (the canonical
 *     code is part of the bundle's eventual contract; DE-005 will
 *     inherit the constructor shape);
 *   - exposes {@see getCode} as the string code so callers can switch
 *     on it without parsing the message.
 */
final class DomainException extends SplDomainException
{
    public function __construct(string $message = '', string $code = 'domain.error', ?Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
        $this->code = $code;
    }
}
