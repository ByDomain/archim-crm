<?php

declare(strict_types=1);

namespace ArchIM\Crm\PublishedLanguage\Command;

use ArchIM\Crm\Opportunity\OpportunityPlan;
use ArchIM\Crm\Opportunity\OpportunityTitle;
use ArchIM\Crm\Opportunity\StageName;
use ArchIM\Crm\PublishedLanguage\OpportunityId;
use ArchIM\Crm\PublishedLanguage\PartyId;
use Assert\Assertion;

/** An opportunity with the party `party`, in the open stage `stage`, with its first plan. */
final readonly class OpenOpportunity
{
    public function __construct(
        public OpportunityId $opportunityId,
        public PartyId $party,
        public OpportunityTitle $title,
        public StageName $stage,
        public OpportunityPlan $plan,
        public \DateTimeImmutable $openedAt,
    ) {
        Assertion::same($openedAt->getOffset(), 0, 'An opportunity is opened at a moment in UTC');
    }
}
