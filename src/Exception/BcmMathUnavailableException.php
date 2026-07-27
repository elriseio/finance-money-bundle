<?php

declare(strict_types=1);

namespace Elrise\Finance\Bundle\Money\Exception;

use Throwable;

/**
 * Raised on the first decimal arithmetic call when the host runtime
 * does not provide the BCMath extension. The bundle is BCMath-only by
 * design (ADR-0002); the float-free contract cannot be honoured
 * without it.
 *
 * The structured context is empty: the cause is environmental, not
 * data-dependent. Operators reading the log need to install the
 * extension or switch to a BCMath-enabled runtime.
 */
final class BcmMathUnavailableException extends DomainException
{
    public const CODE_EXT_MISSING = 'EXT_MISSING';

    /**
     * @param array<string, mixed> $context
     */
    public function __construct(string $message, array $context = [], ?Throwable $previous = null)
    {
        parent::__construct($message, $context, $previous);
    }

    public function errorCode(): string
    {
        return self::CODE_EXT_MISSING;
    }
}
