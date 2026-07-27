<?php

declare(strict_types=1);

namespace Elrise\Finance\Bundle\Money\Exception;

use ArithmeticError;
use Throwable;

/**
 * Raised when a binary arithmetic operation cannot proceed because
 * the divisor is zero.
 *
 * This class deliberately mirrors the SPL `\DivisionByZeroException`
 * surface that PHP 7.x used to ship: it extends `\ArithmeticError`,
 * so any caller catching `\ArithmeticError` continues to work. PHP
 * 8.0 removed the SPL class in favour of `\DivisionByZeroError`;
 * the bundle exposes its own class so the contract stated in
 * ADR-0004 (`Money::dividedBy` raises `DivisionByZeroException`) is
 * satisfied uniformly across the supported PHP range.
 *
 * The structured error code `DIVISION_BY_ZERO` is exposed via
 * `errorCode()` for parity with the other bundle exceptions
 * (DE-005 taxonomy).
 */
final class DivisionByZeroException extends ArithmeticError
{
    public function __construct(string $message, ?Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }

    public function errorCode(): string
    {
        return 'DIVISION_BY_ZERO';
    }
}
