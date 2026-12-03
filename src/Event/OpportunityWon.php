<?php

declare(strict_types=1);

namespace ArchIM\Crm\Event;

use ArchIM\Crm\PublishedLanguage\OpportunityId;
use ArchIM\Crm\PublishedLanguage\PartyId;
use ArchIM\Quantity\Money\Money;
use Ecotone\Modelling\Attribute\NamedEvent;

#[NamedEvent(self::NAME)]
final readonly class OpportunityWon
{
    public const string NAME = 'crm.opportunity_won';

    public function __construct(
        public OpportunityId $opportunityId,
        public PartyId $party,
        public Money $actualValue,
        public \DateTimeImmutable $wonAt,
    ) {}
}
