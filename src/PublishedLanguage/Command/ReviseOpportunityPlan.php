<?php

declare(strict_types=1);

namespace ArchIM\Crm\PublishedLanguage\Command;

use ArchIM\Crm\Opportunity\OpportunityPlan;
use ArchIM\Crm\PublishedLanguage\OpportunityId;
use Assert\Assertion;
use Ecotone\Modelling\Attribute\TargetIdentifier;

/** A new plan of the opportunity, kept with the earlier ones; the same plan again changes nothing. */
final readonly class ReviseOpportunityPlan
{
    public function __construct(
        #[TargetIdentifier]
        public OpportunityId $opportunityId,
        public OpportunityPlan $plan,
        public \DateTimeImmutable $revisedAt,
    ) {
        Assertion::same($revisedAt->getOffset(), 0, 'A plan is revised at a moment in UTC');
    }
}
