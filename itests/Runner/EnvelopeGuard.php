<?php

declare(strict_types=1);

namespace Elrise\Finance\Bundle\Money\Itests\Runner;

use Elrise\Finance\Bundle\Money\Itests\Contract\NoAmountRegex;

/**
 * Guard for the canonical load-test envelope (DE-012).
 *
 * Walks every string-valued field in the envelope and throws
 * {@see EnvelopeGuardException} when the value matches the
 * digit-decimal pattern from
 * {@see NoAmountRegex::PATTERN} and the field name is not in the
 * documented allow-list (`run_id`, `seedHex`, `seed_hex`).
 *
 * The guard is the second line of defence after the scenario
 * runtime checks (DE-010 / DE-011 / the smoke-scenario.sh bash
 * wrapper). It is intentionally conservative: a false positive
 * is a test failure that a human reads in seconds; a false
 * negative is a privacy event.
 */
final class EnvelopeGuard
{
    /**
     * @param array<int|string, mixed> $envelope
     *
     * @throws EnvelopeGuardException
     */
    public static function assertNoAmounts(array $envelope): void
    {
        self::walk($envelope, '');
    }

    /**
     * @param array<int|string, mixed> $node
     *
     * @throws EnvelopeGuardException
     */
    private static function walk(array $node, string $path): void
    {
        foreach ($node as $key => $value) {
            $childPath = $path === '' ? (string) $key : $path . '.' . (string) $key;
            if (is_string($value)) {
                if (NoAmountRegex::matches($value) && !self::isAllowedField((string) $key)) {
                    throw new EnvelopeGuardException(sprintf(
                        'Envelope carries a raw-money pattern in field "%s" (value: %s). Only %s are permitted to contain such patterns.',
                        $childPath,
                        $value,
                        implode(', ', NoAmountRegex::ALLOWED_FIELDS),
                    ));
                }
                continue;
            }
            if (is_array($value)) {
                self::walk($value, $childPath);
            }
        }
    }

    private static function isAllowedField(string $key): bool
    {
        return in_array($key, NoAmountRegex::ALLOWED_FIELDS, true);
    }
}
