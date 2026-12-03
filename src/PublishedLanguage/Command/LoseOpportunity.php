<?php

declare(strict_types=1);

namespace ArchIM\Crm\PublishedLanguage\Command;

use ArchIM\Crm\Opportunity\LossReason;
use ArchIM\Crm\PublishedLanguage\OpportunityId;
use Assert\Assertion;
use Ecotone\Modelling\Attribute\TargetIdentifier;

/** The opportunity is lost, for `reason`. Final; losing it again for the same reason changes nothing. */
final readonly class LoseOpportunity
{
    public function __construct(
        #[TargetIdentifier]
        public OpportunityId $opportunityId,
        public LossReason $reason,
        public \DateTimeImmutable $lostAt,
    ) {
        Assertion::same($lostAt->getOffset(), 0, 'An opportunity is lost at a moment in UTC');
    }
}
