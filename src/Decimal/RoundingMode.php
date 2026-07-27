<?php

declare(strict_types=1);

namespace Elrise\Finance\Bundle\Money\Decimal;

/**
 * Canonical rounding modes supported by the bundle's monetary engine.
 *
 * Each case carries the canonical BCMath bias string used to perform
 * half-step rounding via bcadd (for HALF_UP the bias is 0.5 * 10^-scale,
 * which produces "round half towards positive infinity" semantics; this
 * matches IEEE 754 "round half up" and the issue spec's property
 * `quantize(0, HALF_UP) === bcadd($value, '0.5', 0)`).
 * The half-step boundaries are documented per case because PHP floats
 * cannot represent the half-step exactly.
 */
enum RoundingMode: string
{
    /**
     * Round half towards positive infinity. Implemented as
     * `bcadd($value, '0.5 * 10^-scale', $scale)`. Equivalent to IEEE 754
     * "round half up".
     * Example: 2.5 -> 3, -2.5 -> -2, 1.235 @ scale 2 -> 1.24.
     */
    case HALF_UP = 'half_up';

    /**
     * Banker's rounding. Round half to even. Implemented as HALF_UP
     * after biasing the LSB of the half-step down by one unit when the
     * result-pre-rounding is odd.
     * Example: 2.5 -> 2, 3.5 -> 4, 1.235 @ scale 2 -> 1.24.
     */
    case HALF_EVEN = 'half_even';

    /**
     * Round half toward zero. Bias: -0.5 * 10^-scale.
     * Example: 2.5 -> 2, -2.5 -> -2.
     */
    case HALF_DOWN = 'half_down';

    /**
     * Truncate toward zero. No bias.
     * Example: 2.9 -> 2, -2.9 -> -2.
     */
    case DOWN = 'down';

    /**
     * Round away from zero. Bias: +(|x|/x) * 0.5 * 10^-scale.
     * Example: 2.1 -> 3, -2.1 -> -3.
     */
    case UP = 'up';

    /**
     * Round toward positive infinity. Bias: +0.5 * 10^-scale for
     * positive operands, none for negative.
     * Example: 2.1 -> 3, -2.9 -> -2.
     */
    case CEILING = 'ceiling';

    /**
     * Round toward negative infinity. Bias: -0.5 * 10^-scale for
     * negative operands, none for positive.
     * Example: 2.9 -> 2, -2.1 -> -3.
     */
    case FLOOR = 'floor';
}
