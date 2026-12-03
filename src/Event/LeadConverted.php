<?php

declare(strict_types=1);

namespace ArchIM\Crm\Event;

use ArchIM\Crm\Lead\ProposedOpportunity;
use ArchIM\Crm\PublishedLanguage\LeadId;
use ArchIM\Crm\PublishedLanguage\OpportunityId;
use ArchIM\Crm\PublishedLanguage\PartyId;
use Ecotone\Modelling\Attribute\NamedEvent;

/**
 * The lead is `party`: registered by Party (`registered`, a person when `person`) or a party CRM knew. The
 * opportunity is opened under `opportunityId` in the same transaction.
 */
#[NamedEvent(self::NAME)]
final readonly class LeadConverted
{
    public const string NAME = 'crm.lead_converted';

    public function __construct(
        public LeadId $leadId,
        public PartyId $party,
        public bool $registered,
        public bool $person,
        public ProposedOpportunity $opportunity,
        public OpportunityId $opportunityId,
        public \DateTimeImmutable $convertedAt,
    ) {}
}
