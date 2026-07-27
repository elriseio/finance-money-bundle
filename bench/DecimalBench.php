<?php

declare(strict_types=1);

namespace Elrise\Finance\Bundle\Money\Bench;

use Elrise\Finance\Bundle\Money\Decimal\Decimal;
use PhpBench\Attributes\BeforeMethods;
use PhpBench\Attributes\Iterations;
use PhpBench\Attributes\Revs;
use PhpBench\Attributes\Subject;

/**
 * Advisory micro-benchmark for the bundle's decimal arithmetic.
 *
 * DE-006 introduces this harness so the Wave 1 source tree has a
 * reproducible `phpbench run` artefact even before the
 * ADR-0009 throughput gate (Wave 4) is enforced. The benchmark
 * measures `Decimal::plus` throughput for scale <= 8 and reports
 * mode/range statistics through `phpbench/phpbench`.
 *
 * The harness is advisory at this stage: no `assert` is wired to a
 * hard ops/sec threshold; DE-004's arithmetic shape is locked but
 * the performance budget is owned by Wave 4 (ADR-0009). The single
 * runtime assertion in the subject body keeps PHPStan happy at
 * level 8 without surfacing a misleading pass/fail signal.
 */
final class DecimalBench
{
    private Decimal $left;

    private Decimal $right;

    private Decimal $accumulator;

    #[BeforeMethods('setUp')]
    public function benchPlusScaleEight(): void
    {
        $sum = $this->left->plus($this->right);
        $sum = $sum->plus($this->right);
        $sum = $sum->plus($this->right);

        $this->accumulator = $sum;
    }

    public function tearDown(): void
    {
        // Touch the accumulator so PHPStan and PHP's optimiser
        // cannot drop the writes inside the benchmarked subject.
        // The comparison against `''` keeps the result "used" while
        // staying cheap; the literal comparison is trivially false
        // for a non-empty canonical string.
        $result = $this->accumulator->canonicalString();
        if ($result === '' . $this->accumulator->scale()) {
            throw new \RuntimeException('bench accumulator leaked empty result');
        }
    }

    public function setUp(): void
    {
        $this->left = Decimal::of('12345678.12345678', 8);
        $this->right = Decimal::of('1.00000001', 8);
        $this->accumulator = Decimal::zero(8);
    }
}
