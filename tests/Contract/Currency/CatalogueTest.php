<?php

declare(strict_types=1);

namespace Elrise\Finance\Bundle\Money\Tests\Contract\Currency;

use PHPUnit\Framework\TestCase;

/**
 * Contract test for the curated currency catalogue shipped with the
 * bundle.
 *
 * The catalogue lives at
 * `src/Resources/config/catalogue.json` and is generated from
 * `src/Resources/config/catalogue.source.json` by the
 * `composer catalogue:generate` script. The contract asserts the
 * invariants ADR-0003 placed on the v1 baseline:
 *
 *   - exactly four codes are shipped (BTC, ETH, USDT, XOF);
 *   - each entry has a valid scale (0 <= scale <= 18);
 *   - `catalogue_version` is a positive integer (never 0);
 *   - adding a new code to the catalogue fails this test on
 *     purpose, so the addition is an explicit architectural
 *     decision (a new ADR) rather than silent drift.
 */
final class CatalogueTest extends TestCase
{
    private const CATALOGUE_PATH = __DIR__ . '/../../../src/Resources/config/catalogue.json';

    /**
     * @return array{catalogue_version: int, entries: list<array<string, mixed>>}
     */
    private function loadCatalogue(): array
    {
        $path = realpath(self::CATALOGUE_PATH);
        self::assertNotFalse($path, sprintf('Catalogue not found at %s.', self::CATALOGUE_PATH));

        $raw = file_get_contents($path);
        self::assertNotFalse($raw, 'Failed to read catalogue.json.');

        /** @var mixed $decoded */
        $decoded = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($decoded);
        self::assertArrayHasKey('catalogue_version', $decoded);
        self::assertArrayHasKey('entries', $decoded);

        $catalogueVersion = $decoded['catalogue_version'];
        $entries = $decoded['entries'];
        self::assertIsInt($catalogueVersion);
        self::assertIsArray($entries);

        foreach ($entries as $entry) {
            self::assertIsArray($entry);
        }

        return [
            'catalogue_version' => $catalogueVersion,
            'entries' => array_values($entries),
        ];
    }

    public function testCatalogueHasExactlyFourEntries(): void
    {
        $catalogue = $this->loadCatalogue();

        self::assertCount(
            4,
            $catalogue['entries'],
            'Curated catalogue v1 ships with exactly four codes; adding a new code must update this test alongside ADR-0003.',
        );
    }

    public function testCatalogueContainsTheLockedCodes(): void
    {
        $catalogue = $this->loadCatalogue();
        $codes = array_map(static fn (array $e): string => (string) $e['code'], $catalogue['entries']);

        sort($codes);
        self::assertSame(['BTC', 'ETH', 'USDT', 'XOF'], $codes);
    }

    public function testCatalogueVersionIsPositive(): void
    {
        $catalogue = $this->loadCatalogue();

        self::assertIsInt($catalogue['catalogue_version']);
        self::assertGreaterThan(0, $catalogue['catalogue_version'], 'catalogue_version must be a positive integer.');
    }

    /**
     * @dataProvider entryProvider
     *
     * @param array<string, mixed> $entry
     */
    public function testEachEntryHasValidScale(array $entry): void
    {
        self::assertArrayHasKey('scale', $entry);
        self::assertIsInt($entry['scale']);
        self::assertGreaterThanOrEqual(0, $entry['scale']);
        self::assertLessThanOrEqual(18, $entry['scale']);
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function entryProvider(): iterable
    {
        $path = realpath(self::CATALOGUE_PATH);
        self::assertNotFalse($path);

        $raw = file_get_contents($path);
        self::assertNotFalse($raw);

        $catalogue = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        foreach ($catalogue['entries'] as $entry) {
            yield (string) $entry['code'] => [$entry];
        }
    }

    public function testBtcHasScaleEightAndCryptoType(): void
    {
        $catalogue = $this->loadCatalogue();
        $btc = $this->findEntry($catalogue, 'BTC');

        self::assertSame(8, $btc['scale']);
        self::assertSame('Crypto', $btc['type']);
    }

    public function testEthHasScaleEighteenAndCryptoType(): void
    {
        $catalogue = $this->loadCatalogue();
        $eth = $this->findEntry($catalogue, 'ETH');

        self::assertSame(18, $eth['scale']);
        self::assertSame('Crypto', $eth['type']);
    }

    public function testUsdtHasScaleSixAndCryptoType(): void
    {
        $catalogue = $this->loadCatalogue();
        $usdt = $this->findEntry($catalogue, 'USDT');

        self::assertSame(6, $usdt['scale']);
        self::assertSame('Crypto', $usdt['type']);
    }

    public function testXofHasScaleZeroAndFiatType(): void
    {
        $catalogue = $this->loadCatalogue();
        $xof = $this->findEntry($catalogue, 'XOF');

        self::assertSame(0, $xof['scale']);
        self::assertSame('Fiat', $xof['type']);
    }

    public function testCatalogueEntriesAreSortedByCode(): void
    {
        $catalogue = $this->loadCatalogue();
        $codes = array_map(static fn (array $e): string => (string) $e['code'], $catalogue['entries']);
        $sorted = $codes;
        sort($sorted);

        self::assertSame($sorted, $codes, 'catalogue.json entries must be sorted by code ascending so the catalogue_version is reproducible.');
    }

    public function testCatalogueHasNoDuplicateCodes(): void
    {
        $catalogue = $this->loadCatalogue();
        $codes = array_map(static fn (array $e): string => (string) $e['code'], $catalogue['entries']);

        self::assertSame(count($codes), count(array_unique($codes)), 'catalogue.json must not contain duplicate codes.');
    }

    /**
     * @param array{catalogue_version: int, entries: list<array<string, mixed>>} $catalogue
     *
     * @return array<string, mixed>
     */
    private function findEntry(array $catalogue, string $code): array
    {
        foreach ($catalogue['entries'] as $entry) {
            if ((string) $entry['code'] === $code) {
                return $entry;
            }
        }

        self::fail(sprintf('Catalogue missing code "%s".', $code));
    }
}
