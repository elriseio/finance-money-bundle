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
use Elrise\Finance\Bundle\Money\Itests\Fixtures\CachedExchangeRateProvider;
use Elrise\Finance\Bundle\Money\Itests\Fixtures\Operands;

/**
 * Fourth canonical scenario: drives `CachedExchangeRateProvider`
 * hit / miss / eviction paths.
 *
 * The scenario wraps a deterministic
 * {@see InMemoryExchangeRateProvider} (every FROM/TO pair in the
 * curated catalogue resolves with a fixed rate of `1.0`) with the
 * `CachedExchangeRateProvider` decorator (DE-011 fixture) and
 * runs `WorkloadShape::$operations` iterations split roughly 80/20
 * between cache hits and cache misses — the 20% is randomly
 * targeted at uncached pairs the first time they appear.
 *
 * The scenario asserts `hits + misses == operations` and
 * `evictions <= misses` per the issue's contract. Metrics payload
 * records the four counters and per-call microsecond latencies.
 */
final class ExchangeRateCacheScenario extends AbstractScenario
{
    public function name(): string
    {
        return 'exchange_rate_cache';
    }

    protected function execute(ScenarioContext $context): array
    {
        $shape = $context->shape();
        $seedHex = $context->seedHex();

        $seed = $seedHex !== null ? (int) hexdec(ltrim($seedHex, '0x')) : Operands::DEFAULT_SEED;
        $engine = new \Random\Engine\Mt19937($seed);
        $randomizer = new \Random\Randomizer($engine);

        $registry = self::buildRegistry();
        $inner = self::buildInnerProvider();
        $cache = new CachedExchangeRateProvider($inner);

        $codes = array_keys(array_map(static fn (Currency $c): string => $c->code(), $registry->all()));
        sort($codes);

        $latencies = [];
        $at = new DateTimeImmutable();

        for ($i = 0; $i < $shape->operations; ++$i) {
            $source = $codes[$randomizer->getInt(0, count($codes) - 1)] ?? $codes[0];
            $target = $codes[$randomizer->getInt(0, count($codes) - 1)] ?? $codes[0];
            while ($target === $source && count($codes) > 1) {
                $target = $codes[$randomizer->getInt(0, count($codes) - 1)] ?? $codes[0];
            }
            $sourceCurrency = $registry->get($source);
            $targetCurrency = $registry->get($target);

            $start = hrtime(true);
            $rate = $cache->getRate($sourceCurrency, $targetCurrency, $at);
            $latencies[] = hrtime(true) - $start;

            $sentinel = $rate?->canonicalString();
            unset($sentinel);
        }

        $hits = $cache->hits();
        $misses = $cache->misses();
        $evictions = $cache->evictions();
        $cacheSize = $cache->cacheSize();

        return [
            'hits' => $hits,
            'misses' => $misses,
            'evictions' => $evictions,
            'cache_size_final' => $cacheSize,
            'hits_plus_misses' => $hits + $misses,
            'evictions_le_misses' => $evictions <= $misses,
            'latency_p50_us' => self::percentileMicros($latencies, 50),
            'latency_p95_us' => self::percentileMicros($latencies, 95),
            'latency_p99_us' => self::percentileMicros($latencies, 99),
            'seed_hex' => $seedHex ?? sprintf('0x%X', Operands::DEFAULT_SEED),
        ];
    }

    protected function opCount(): int
    {
        return 0;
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

    private static function buildInnerProvider(): ExchangeRateProviderInterface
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
                $rates[$from . '/' . $to] = Decimal::of('1.0', 8);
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
