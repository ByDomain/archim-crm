<?php

declare(strict_types=1);

namespace ArchIM\Crm\PublishedLanguage\Command;

use ArchIM\Crm\Lead\ProposedOpportunity;
use ArchIM\Crm\PublishedLanguage\LeadId;
use ArchIM\Crm\PublishedLanguage\PartyId;
use Assert\Assertion;
use Ecotone\Modelling\Attribute\TargetIdentifier;

/**
 * The qualified lead turns out to be a party CRM already knows: nothing is registered in Party, the opportunity is
 * opened with that party at once, and the prospect's own data is erased, since Party holds the party's.
 */
final readonly class ConvertLeadToKnownParty
{
    public function __construct(
        #[TargetIdentifier]
        public LeadId $leadId,
        public PartyId $party,
        public ProposedOpportunity $opportunity,
        public \DateTimeImmutable $convertedAt,
    ) {
        Assertion::same($convertedAt->getOffset(), 0, 'A lead is converted at a moment in UTC');
    }
}
