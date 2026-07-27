<?php

declare(strict_types=1);

namespace Elrise\Finance\Bundle\Money\ValueObject;

use DateTimeImmutable;
use Elrise\Finance\Bundle\Money\Contract\ConversionResultInterface;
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
 *
 * The class is `final readonly` — once built, the metadata is
 * immutable and safe to forward into log/audit pipelines without
 * further defensive copying.
 */
final readonly class ConversionResult implements ConversionResultInterface
{
    public function __construct(
        public Money $from,
        public Money $to,
        public string $rate,
        public ?string $source = null,
        public ?DateTimeImmutable $at = null,
    )
    {
    }

    public function from(): Money
    {
        return $this->from;
    }

    public function to(): Money
    {
        return $this->to;
    }

    public function rate(): string
    {
        return $this->rate;
    }

    public function source(): ?string
    {
        return $this->source;
    }

    public function at(): ?DateTimeImmutable
    {
        return $this->at;
    }
}
