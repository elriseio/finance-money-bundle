<?php

declare(strict_types=1);

namespace Elrise\Finance\Bundle\Money\Exception;

use Throwable;

/**
 * Raised when an arithmetic or scale-conversion operation cannot
 * proceed because the source and target scales are incompatible, or
 * because the caller requested a negative scale that the engine cannot
 * represent.
 *
 * Codes:
 *  - `INCOMPATIBLE_SCALE` — the operation requires scales that the
 *    engine cannot reconcile (e.g. quantize from a higher scale to a
 *    lower scale without a rounding mode);
 *  - `NEGATIVE_SCALE` — the caller requested a scale below zero; the
 *    bundle's contract rejects negative scales up-front.
 *
 * The structured context carries `scale_from` and `scale_to` so log
 * aggregators can identify the offending call site without parsing
 * the message.
 */
final class MathScaleException extends DomainException
{
    public const CODE_INCOMPATIBLE_SCALE = 'INCOMPATIBLE_SCALE';
    public const CODE_NEGATIVE_SCALE = 'NEGATIVE_SCALE';

    private string $errorCode;

    /**
     * @param array<string, mixed> $context
     */
    public function __construct(
        string $message,
        array $context = [],
        string $errorCode = self::CODE_INCOMPATIBLE_SCALE,
        ?Throwable $previous = null,
    )
    {
        parent::__construct($message, $context, $previous);
        $this->errorCode = $errorCode;
    }

    public function errorCode(): string
    {
        return $this->errorCode;
    }
}
