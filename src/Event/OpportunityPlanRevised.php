<?php

declare(strict_types=1);

namespace ArchIM\Crm\Event;

use ArchIM\Crm\Opportunity\OpportunityPlan;
use ArchIM\Crm\PublishedLanguage\OpportunityId;
use ArchIM\Crm\PublishedLanguage\PartyId;
use Ecotone\Modelling\Attribute\NamedEvent;

#[NamedEvent(self::NAME)]
final readonly class OpportunityPlanRevised
{
    public const string NAME = 'crm.opportunity_plan_revised';

    public function __construct(
        public OpportunityId $opportunityId,
        public PartyId $party,
        public OpportunityPlan $plan,
        public \DateTimeImmutable $revisedAt,
    ) {}
}
