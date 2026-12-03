<?php

declare(strict_types=1);

namespace ArchIM\Crm\Event;

use ArchIM\Crm\PublishedLanguage\InteractionId;
use ArchIM\Crm\PublishedLanguage\OpportunityId;
use ArchIM\Crm\PublishedLanguage\PartyId;
use Ecotone\Modelling\Attribute\NamedEvent;

#[NamedEvent(self::NAME)]
final readonly class InteractionLinked
{
    public const string NAME = 'crm.opportunity_interaction_linked';

    public function __construct(
        public OpportunityId $opportunityId,
        public PartyId $party,
        public InteractionId $interactionId,
        public \DateTimeImmutable $linkedAt,
    ) {}
}
