<?php

declare(strict_types=1);

namespace Elrise\Finance\Bundle\Money\Exception;

use Throwable;

/**
 * Structured-log renderer for `Throwable` instances.
 *
 * Produces a JSON-friendly payload suitable for PSR-3 loggers and the
 * host application's exception handler. The renderer is the canonical
 * surface for moving bundle exceptions into log aggregation pipelines;
 * direct callers on `Throwable::getMessage()` and `Throwable::getFile()`
 * are discouraged because they leak absolute host paths.
 *
 * Output shape:
 *  - `class`: the FQN of the exception (never an absolute path);
 *  - `message`: the human-readable message (kept verbatim because the
 *    bundle never embeds raw amounts in messages);
 *  - `context`: the structured payload (only present when the
 *    exception is a {@see DomainException}; empty array otherwise);
 *  - `file`: the file basename only — absolute host paths are
 *    stripped, leaving only `Money.php:42` rather than
 *    `/var/www/.../src/Money.php:42`;
 *  - `line`: the line number.
 *
 * Secret-pattern redaction (allow-list of secret field names, sensitive
 * URL fragments, etc.) is delegated to a Wave 5 adapter per ADR-0009.
 * The current implementation enforces the minimal invariant required by
 * DE-005: the renderer never exposes the raw `value` field of an
 * `InvalidAmountException`; only the SHA-256 `value_hash` is present.
 */
final class ThrowableRenderer
{
    /**
     * @return array{
     *     class: class-string,
     *     message: string,
     *     context: array<string, mixed>,
     *     file: string,
     *     line: int,
     * }
     */
    public static function toLoggableArray(Throwable $e, bool $includeTrace = false): array
    {
        unset($includeTrace);

        $context = $e instanceof DomainException ? $e->context() : [];

        return [
            'class' => $e::class,
            'message' => $e->getMessage(),
            'context' => $context,
            'file' => self::sanitizeFile($e->getFile()),
            'line' => $e->getLine(),
        ];
    }

    /**
     * Strip every directory component from the file path so the host's
     * absolute filesystem layout does not leak into log payloads.
     */
    private static function sanitizeFile(string $file): string
    {
        $separator = strrpos($file, DIRECTORY_SEPARATOR);
        if ($separator === false) {
            return $file;
        }

        return substr($file, $separator + 1);
    }
}
