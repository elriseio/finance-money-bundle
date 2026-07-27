<?php

declare(strict_types=1);

namespace Elrise\Finance\Bundle\Money\Tests\Contract\Itests;

use Elrise\Finance\Bundle\Money\Itests\Runner\EnvelopeGuard;
use Elrise\Finance\Bundle\Money\Itests\Runner\EnvelopeGuardException;
use PHPUnit\Framework\TestCase;

/**
 * Contract test for `EnvelopeGuard` (DE-012).
 *
 * Locks the allow-list semantics: the guard accepts `seedHex`,
 * `run_id`, and `seed_hex` (hex strings) and rejects every other
 * string field that matches the no-amount digit-decimal pattern.
 */
final class EnvelopeGuardTest extends TestCase
{
    public function testAssertNoAmountsAllowsSeedHex(): void
    {
        EnvelopeGuard::assertNoAmounts([
            'seedHex' => '0xC0FFEE',
            'run_id' => '0123456789abcdef',
        ]);

        // No exception was thrown — pass.
        $this->expectNotToPerformAssertions();
    }

    public function testAssertNoAmountsAllowsSeedHexSnakeCase(): void
    {
        EnvelopeGuard::assertNoAmounts([
            'seed_hex' => '0xC0FFEE',
        ]);

        $this->expectNotToPerformAssertions();
    }

    public function testAssertNoAmountsRejectsRawMoneyAmount(): void
    {
        $this->expectException(EnvelopeGuardException::class);

        EnvelopeGuard::assertNoAmounts([
            'amount' => '12.34',
        ]);
    }

    public function testAssertNoAmountsRejectsNestedAmount(): void
    {
        $this->expectException(EnvelopeGuardException::class);
        $this->expectExceptionMessageMatches('/scenario_result\.metrics/');

        EnvelopeGuard::assertNoAmounts([
            'scenario_result' => [
                'metrics' => [
                    'latency_p50_us' => 5,
                    'amount' => '100.50',
                ],
            ],
        ]);
    }

    public function testAssertNoAmountsRejectsAmountInNotesField(): void
    {
        $this->expectException(EnvelopeGuardException::class);
        $this->expectExceptionMessageMatches('/notes/');

        EnvelopeGuard::assertNoAmounts([
            'run_id' => '0123456789abcdef',
            'notes' => ['seed: 0xC0FFEE, value: 100.50'],
        ]);
    }

    public function testAssertNoAmountsAllowsEmptyAndNonStringFields(): void
    {
        EnvelopeGuard::assertNoAmounts([
            'envelope_version' => 1,
            'operations' => 100,
            'errors' => 0,
            'peak_rss_bytes' => 30_000_000,
            'latency_ms' => ['p50_ms' => 0.050, 'p95_ms' => 0.095, 'p99_ms' => 0.099, 'samples' => 100],
            'notes' => [],
            'scenario_result' => [
                'operations' => 100,
                'metrics' => ['plus_calls' => 100],
            ],
        ]);

        $this->expectNotToPerformAssertions();
    }

    public function testGuardExceptionMessageNamesTheOffendingField(): void
    {
        try {
            EnvelopeGuard::assertNoAmounts([
                'amount' => '12.34',
            ]);
            self::fail('Expected EnvelopeGuardException was not thrown.');
        } catch (EnvelopeGuardException $e) {
            self::assertStringContainsString('amount', $e->getMessage());
            self::assertStringContainsString('12.34', $e->getMessage());
        }
    }
}
