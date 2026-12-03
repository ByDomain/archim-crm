<?php

declare(strict_types=1);

namespace ArchIM\Crm\ReadModel;

/**
 * The forecast in one currency: how many open opportunities, their expected value, and that value weighted by the
 * probability of their stages. Amounts are decimal strings.
 */
final readonly class ForecastLine
{
    public function __construct(
        public string $currency,
        public int $opportunities,
        public string $expected,
        public string $weighted,
    ) {}
}
