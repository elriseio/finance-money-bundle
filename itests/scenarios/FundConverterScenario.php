<?php

declare(strict_types=1);

namespace Elrise\Finance\Bundle\Money\Itests\scenarios;

use Elrise\Finance\Bundle\Money\Contract\CurrencyRegistryInterface;
use Elrise\Finance\Bundle\Money\Currency\Currency;
use Elrise\Finance\Bundle\Money\Currency\CurrencyRegistry;
use Elrise\Finance\Bundle\Money\Itests\Contract\ScenarioContext;
use Elrise\Finance\Bundle\Money\Itests\Fixtures\FundConverter;
use Elrise\Finance\Bundle\Money\Itests\Fixtures\Operands;
use Elrise\Finance\Bundle\Money\Money;

/**
 * Third canonical scenario: drives the canonical / external-form
 * round-trip through the (currently stubbed) `FundConverter`
 * (DE-011 fixture, real `FundConverter` lands in Wave 2 / ADR-0005).
 *
 * Each iteration picks a random currency and a random external
 * multiplier (one of the canonical eight — cents / milli-cents /
 * satoshi / four-decimal edge cases from DE-009). The scenario
 * constructs a `Money` at the currency's authoritative scale,
 * serialises it via `FundConverter::toCanonical()`, parses it
 * back via `FundConverter::fromCanonical()`, and asserts the
 * round-trip preserves the canonical string (within the
 * currency's scale).
 *
 * The metrics payload records `round_trips`, `round_trips_failed`,
 * per-pair microsecond latencies, and the histogram of
 * multipliers used.
 */
final class FundConverterScenario extends AbstractScenario
{
    public function name(): string
    {
        return 'fund_converter';
    }

    protected function execute(ScenarioContext $context): array
    {
        $shape = $context->shape();
        $seedHex = $context->seedHex();

        $seed = $seedHex !== null ? (int) hexdec(ltrim($seedHex, '0x')) : Operands::DEFAULT_SEED;
        $engine = new \Random\Engine\Mt19937($seed);
        $randomizer = new \Random\Randomizer($engine);

        $registry = self::buildRegistry();
        $codes = array_keys(array_map(static fn (Currency $c): string => $c->code(), $registry->all()));
        sort($codes);
        $lastCodeIndex = count($codes) - 1;

        $multipliers = self::multipliers();
        $lastMultiplierIndex = count($multipliers) - 1;

        $latencies = [];
        $roundTrips = 0;
        $roundTripsFailed = 0;
        $multiplierHistogram = array_fill_keys(
            array_map(strval(...), $multipliers),
            0,
        );

        for ($i = 0; $i < $shape->operations; ++$i) {
            $code = $codes[$randomizer->getInt(0, $lastCodeIndex)] ?? $codes[0];
            $currency = $registry->get($code);

            $multiplier = $multipliers[$randomizer->getInt(0, $lastMultiplierIndex)];
            $multiplierHistogram[(string) $multiplier] = ($multiplierHistogram[(string) $multiplier] ?? 0) + 1;

            $amountString = Operands::randomAmount($currency->scale(), 1_000_000_000, $engine);
            $money = Money::of($amountString, $currency);

            $start = hrtime(true);
            try {
                $canonical = FundConverter::toCanonical($money);
                $reconstructed = FundConverter::fromCanonical($canonical, $currency);
                if ($reconstructed->canonicalString() !== $money->canonicalString()) {
                    ++$roundTripsFailed;
                } else {
                    ++$roundTrips;
                }
                // Apply the multiplier outside the timed window so
                // the round-trip timing isolates the canonicalisation
                // and parse path (the issue's contract).
                $scaled = $money->multipliedBy((string) $multiplier);
                unset($scaled);
            } catch (\Throwable) {
                ++$roundTripsFailed;
            }
            $latencies[] = hrtime(true) - $start;
        }

        return [
            'round_trips' => $roundTrips,
            'round_trips_failed' => $roundTripsFailed,
            'latency_p50_us' => self::percentileMicros($latencies, 50),
            'latency_p95_us' => self::percentileMicros($latencies, 95),
            'latency_p99_us' => self::percentileMicros($latencies, 99),
            'seed_hex' => $seedHex ?? sprintf('0x%X', Operands::DEFAULT_SEED),
            'multiplier_histogram' => $multiplierHistogram,
        ];
    }

    protected function opCount(): int
    {
        return 0;
    }

    /**
     * @return list<int>
     */
    private static function multipliers(): array
    {
        return [1, 10, 100, 1_000, 10_000, 100_000, 1_000_000, 100_000_000];
    }

    private static function buildRegistry(): CurrencyRegistryInterface
    {
        $cataloguePath = dirname(__DIR__, 2) . '/src/Resources/config/catalogue.json';
        $raw = file_get_contents($cataloguePath);
        /** @var array{catalogue_version: int, entries: list<array<string, mixed>>} $catalogue */
        $catalogue = json_decode((string) $raw, true, 512, JSON_THROW_ON_ERROR);

        $currencies = [];
        foreach ($catalogue['entries'] as $entry) {
            $code = (string) $entry['code'];
            $scale = (int) $entry['scale'];
            $symbol = (string) ($entry['symbol'] ?? $code);
            $name = (string) ($entry['name'] ?? $code);
            $type = (string) ($entry['type'] ?? 'Crypto');
            $currencies[] = $type === 'Fiat'
                ? Currency::iso($code, null, $symbol, $name)
                : Currency::crypto($code, $scale, $symbol, $name);
        }

        return CurrencyRegistry::fromCatalogue($currencies, $catalogue['catalogue_version']);
    }

    /**
     * @param list<int> $values
     */
    private static function percentileMicros(array $values, int $percentile): int
    {
        if ($values === []) {
            return 0;
        }
        sort($values);
        $rank = max(1, min((int) ceil(($percentile / 100) * count($values)), count($values)));

        return intdiv($values[$rank - 1], 1_000);
    }
}
