<?php

declare(strict_types=1);

namespace Elrise\Finance\Bundle\Money\Exception;

use RuntimeException;
use Throwable;

/**
 * Canonical domain-exception base for every bundle exception.
 *
 * Concrete subclasses are `final extends DomainException`, expose a
 * stable string `errorCode()`, and carry a structured
 * `array<string, mixed>` context suitable for log/audit aggregation
 * without leaking sensitive amounts (raw input values are replaced by
 * a SHA-256 hash in `InvalidAmountException`).
 *
 * Surfaces:
 *  - `context(): array<string, mixed>` — read the structured payload;
 *  - `withContext(array $extra): static` — immutable update that
 *    merges `$extra` over the existing context and returns a new
 *    instance;
 *  - `toArray(): array` — JSON-friendly shape `[class, message, context]`
 *    for log pipelines and the host application's exception handler;
 *  - `errorCode(): string` — abstract; stable domain code independent
 *    of `Throwable::getCode()` which is reserved for `int`.
 *
 * The class replaces the original `extends \DomainException` placeholder
 * from DE-003 and the `SplDomainException` thin wrapper. Codes are
 * stable strings, not integers, to keep the contract readable in logs
 * and to make renames obvious (see DE-005 acceptance criteria).
 */
abstract class DomainException extends RuntimeException
{
    /** @var array<string, mixed> */
    private array $context;

    /**
     * @param array<string, mixed> $context
     */
    public function __construct(string $message, array $context = [], ?Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
        $this->context = $context;
    }

    /**
     * @return array<string, mixed>
     */
    final public function context(): array
    {
        return $this->context;
    }

    /**
     * @param array<string, mixed> $extra
     */
    final public function withContext(array $extra): static
    {
        // `Throwable` declares a private `__clone()` that throws, so
        // the standard `clone` keyword is not available. The
        // serialize/unserialize round-trip bypasses that guard while
        // preserving the private state of every concrete subclass;
        // after the round-trip we are back in regular PHP code and
        // may safely overwrite the mutable `context` slot.
        /** @var static $cloned */
        $cloned = unserialize(serialize($this));
        $cloned->context = array_merge($cloned->context, $extra);

        return $cloned;
    }

    /**
     * @return array{class: class-string<static>, message: string, context: array<string, mixed>}
     */
    final public function toArray(): array
    {
        return [
            'class' => static::class,
            'message' => $this->getMessage(),
            'context' => $this->context,
        ];
    }

    /**
     * Stable string code. `getCode()` is reserved by `Throwable`
     * (returns `int`) and is not the right surface for a domain code;
     * this method is the canonical accessor.
     */
    abstract public function errorCode(): string;
}
