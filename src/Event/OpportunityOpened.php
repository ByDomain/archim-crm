<?php

declare(strict_types=1);

namespace ArchIM\Crm\Event;

use ArchIM\Crm\Opportunity\OpportunityPlan;
use ArchIM\Crm\Opportunity\OpportunityTitle;
use ArchIM\Crm\Opportunity\PipelineStage;
use ArchIM\Crm\PublishedLanguage\OpportunityId;
use ArchIM\Crm\PublishedLanguage\PartyId;
use Ecotone\Modelling\Attribute\NamedEvent;

#[NamedEvent(self::NAME)]
final readonly class OpportunityOpened
{
    public const string NAME = 'crm.opportunity_opened';

    public function __construct(
        public OpportunityId $opportunityId,
        public PartyId $party,
        public OpportunityTitle $title,
        public PipelineStage $stage,
        public OpportunityPlan $plan,
        public \DateTimeImmutable $openedAt,
    ) {}
}
