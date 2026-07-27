<?php

declare(strict_types=1);

namespace Elrise\Finance\Bundle\Money\Itests\Runner;

/**
 * Thrown by {@see EnvelopeGuard::assertNoAmounts()} when the
 * envelope carries a string-valued field whose value matches the
 * {@see \Elrise\Finance\Bundle\Money\Itests\Contract\NoAmountRegex::PATTERN}
 * digit-decimal pattern outside the documented allow-list
 * (`run_id`, `seedHex`, `seed_hex`).
 *
 * The exception is a deliberate signal: a raw money amount in a
 * CI envelope is a privacy event, and the throw is the guard's
 * only enforcement mechanism. False positives are cheap (the
 * test fails and a human reads the output); false negatives are
 * not.
 */
final class EnvelopeGuardException extends \RuntimeException
{
}
