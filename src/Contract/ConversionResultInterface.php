<?php

declare(strict_types=1);

namespace Elrise\Finance\Bundle\Money\Contract;

use DateTimeImmutable;
use Elrise\Finance\Bundle\Money\Money;

/**
 * Canonical DTO returned by
 * {@see \Elrise\Finance\Bundle\Money\Contract\ExchangeRateProviderInterface::rateWithMetadata()}
 * and by
 * {@see \Elrise\Finance\Bundle\Money\Money::convertWithMetadata()}.
 *
 * The DTO is the contract layer between the conversion pipeline and
 * audit/observability consumers. `from` and `to` are the canonical
 * Money values on either side of the conversion; `rate` is the
 * BCMath-precise rate string used; `source` is the provider's
 * logical name (`null` when the provider does not surface a name);
 * `at` is the timestamp the rate was sampled at (`null` when the
 * caller did not request a frozen timestamp).
 */
interface ConversionResultInterface
{
    public function from(): Money;

    public function to(): Money;

    public function rate(): string;

    public function source(): ?string;

    public function at(): ?DateTimeImmutable;
}
