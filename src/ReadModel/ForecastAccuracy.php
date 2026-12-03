<?php

declare(strict_types=1);

namespace ArchIM\Crm\ReadModel;

use ArchIM\Crm\PublishedLanguage\OpportunityId;

/**
 * How a closed opportunity went against its plans: the value and day of the first plan and of the last one before it
 * closed, and what happened (`won` for `actualAmount`, or `lost`). Amounts are decimal strings in `currency` of the
 * plans; days are `Y-m-d`.
 */
final readonly class ForecastAccuracy
{
    public function __construct(
        public OpportunityId $opportunityId,
        public string $currency,
        public string $firstAmount,
        public string $firstCloseOn,
        public string $lastAmount,
        public string $lastCloseOn,
        public int $revisions,
        public string $status,
        public ?string $actualAmount,
        public \DateTimeImmutable $closedAt,
    ) {}
}
