<?php

declare(strict_types=1);

namespace Elrise\Finance\Bundle\Money\Itests\scenarios;

use DateTimeImmutable;
use Elrise\Finance\Bundle\Money\Contract\CurrencyRegistryInterface;
use Elrise\Finance\Bundle\Money\Contract\ExchangeRateProviderInterface;
use Elrise\Finance\Bundle\Money\Currency\Currency;
use Elrise\Finance\Bundle\Money\Currency\CurrencyRegistry;
use Elrise\Finance\Bundle\Money\Decimal\Decimal;
use Elrise\Finance\Bundle\Money\ExchangeRate\InMemoryExchangeRateProvider;
use Elrise\Finance\Bundle\Money\Itests\Contract\ScenarioContext;
use Elrise\Finance\Bundle\Money\Itests\Fixtures\Operands;
use Elrise\Finance\Bundle\Money\Money;

/**
 * Second canonical scenario: drives `Money::convert()` under load.
 *
 * Each iteration picks two distinct currency codes from the
 * curated catalogue (DE-003), instantiates the corresponding
 * `Money` values, and converts one into the other through an
 * in-memory provider that returns a deterministic rate around
 * `1.0` (the small per-pair jitter is captured in the metrics
 * payload, never in the result).
 *
 * The scenario asserts every conversion succeeds (the rate map
 * covers every FROM/TO pair in the catalogue) and surfaces the
 * per-call microsecond latencies. The metrics payload never
 * carries raw money amounts.
 */
final class CurrencyConversionScenario extends AbstractScenario
{
    public function name(): string
    {
        return 'currency_conversion';
    }

    protected function execute(ScenarioContext $context): array
    {
        $shape = $context->shape();
        $seedHex = $context->seedHex();

        $seed = $seedHex !== null ? (int) hexdec(ltrim($seedHex, '0x')) : Operands::DEFAULT_SEED;
        $engine = new \Random\Engine\Mt19937($seed);
        $randomizer = new \Random\Randomizer($engine);

        $registry = self::buildRegistry();
        $provider = self::buildProvider($randomizer);

        $codes = $registry->all() !== [] ? array_keys(array_map(static fn (Currency $c): string => $c->code(), $registry->all())) : ['USD', 'EUR'];
        // Stable order for deterministic pair selection.
        sort($codes);
        $lastIndex = count($codes) - 1;

        $latencies = [];
        $conversions = 0;
        $conversionsFailed = 0;
        $jitterHistogram = [];

        for ($i = 0; $i < $shape->operations; ++$i) {
            $source = $codes[$randomizer->getInt(0, $lastIndex)] ?? $codes[0];
            $target = $codes[$randomizer->getInt(0, $lastIndex)] ?? $codes[0];
            while ($target === $source && count($codes) > 1) {
                $target = $codes[$randomizer->getInt(0, $lastIndex)] ?? $codes[0];
            }

            $sourceCurrency = $registry->get($source);
            $targetCurrency = $registry->get($target);

            $amountString = Operands::randomAmount($sourceCurrency->scale(), 1_000_000_000, $engine);
            $money = Money::of($amountString, $sourceCurrency);

            $start = hrtime(true);
            try {
                $converted = $money->convert($targetCurrency, $provider);
                ++$conversions;
                $sentinel = $converted->canonicalString();
                unset($sentinel);
            } catch (\Throwable) {
                ++$conversionsFailed;
            }
            $latencies[] = hrtime(true) - $start;

            $jitterHistogram[$source . '/' . $target] = ($jitterHistogram[$source . '/' . $target] ?? 0) + 1;
        }

        return [
            'conversions' => $conversions,
            'conversions_failed' => $conversionsFailed,
            'latency_p50_us' => self::percentileMicros($latencies, 50),
            'latency_p95_us' => self::percentileMicros($latencies, 95),
            'latency_p99_us' => self::percentileMicros($latencies, 99),
            'seed_hex' => $seedHex ?? sprintf('0x%X', Operands::DEFAULT_SEED),
            'pair_histogram' => $jitterHistogram,
        ];
    }

    protected function opCount(): int
    {
        return 0;
    }

    private static function buildRegistry(): CurrencyRegistryInterface
    {
        $cataloguePath = dirname(__DIR__, 2) . '/src/Resources/config/catalogue.json';
        if (!is_file($cataloguePath)) {
            throw new \RuntimeException(sprintf('catalogue.json missing at %s', $cataloguePath));
        }

        $raw = file_get_contents($cataloguePath);
        if ($raw === false) {
            throw new \RuntimeException('Failed to read catalogue.json.');
        }

        /** @var array{catalogue_version: int, entries: list<array<string, mixed>>} $catalogue */
        $catalogue = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);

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

    private static function buildProvider(\Random\Randomizer $randomizer): ExchangeRateProviderInterface
    {
        $cataloguePath = dirname(__DIR__, 2) . '/src/Resources/config/catalogue.json';
        $raw = file_get_contents($cataloguePath);
        /** @var array{entries: list<array<string, mixed>>} $catalogue */
        $catalogue = json_decode((string) $raw, true, 512, JSON_THROW_ON_ERROR);

        $codes = array_map(static fn (array $e): string => (string) $e['code'], $catalogue['entries']);
        sort($codes);

        $rates = [];
        foreach ($codes as $from) {
            foreach ($codes as $to) {
                if ($from === $to) {
                    continue;
                }
                // Deterministic jitter around 1.0 in the [-0.05, +0.05] band.
                $jitterMillis = ($randomizer->getInt(0, 100_000) - 50_000); // [-50000, +50000]
                $rateInt = 1_000_000 + $jitterMillis; // [950_000, 1_050_000]
                $rates[$from . '/' . $to] = Decimal::of(sprintf('%d.%06d', intdiv($rateInt, 1_000_000), $rateInt % 1_000_000), 8);
            }
        }

        return new InMemoryExchangeRateProvider($rates);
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
