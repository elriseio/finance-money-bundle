<?php

declare(strict_types=1);

namespace Elrise\Finance\Bundle\Money\Currency;

/**
 * Currency kind discriminator.
 *
 * `Fiat` is the ISO-4217 surface: government-issued money with a
 * three-letter alpha code, an optional three-digit numeric code, and
 * a small scale (typically 0, 2, or 3).
 *
 * `Crypto` covers chain-native and chain-specific currencies (BTC,
 * ETH, USDT, plus stable tokens on multiple networks). Scales vary
 * widely and the bundle exposes the contract but does not pre-load
 * every chain-specific variant.
 *
 * `Custom` is the escape hatch for host applications that need to
 * register their own currencies (POINTS, BONUS, GOLD, etc.).
 * Host applications register these through
 * `CurrencyRegistry::mutable()->register(...)`; the bundle does
 * not ship any `Custom` codes in the curated catalogue.
 */
enum CurrencyType: string
{
    case Fiat = 'Fiat';
    case Crypto = 'Crypto';
    case Custom = 'Custom';
}
