<?php

declare(strict_types=1);

namespace ArchIM\Crm\Event;

use ArchIM\Crm\Lead\ProposedOpportunity;
use ArchIM\Crm\Lead\Prospect;
use ArchIM\Crm\PublishedLanguage\LeadId;
use ArchIM\Crm\PublishedLanguage\PartyId;
use Ecotone\Modelling\Attribute\NamedEvent;

/** Party is asked to register `prospect` as `party`; it crosses CRM's durable `crm.party_commands` channel, sealed. */
#[NamedEvent(self::NAME)]
final readonly class LeadConversionRequested
{
    public const string NAME = 'crm.lead_conversion_requested';

    public function __construct(
        public LeadId $leadId,
        public PartyId $party,
        public Prospect $prospect,
        public ProposedOpportunity $opportunity,
        public \DateTimeImmutable $requestedAt,
    ) {}
}
