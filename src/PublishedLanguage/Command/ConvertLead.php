<?php

declare(strict_types=1);

namespace ArchIM\Crm\PublishedLanguage\Command;

use ArchIM\Crm\Lead\ProposedOpportunity;
use ArchIM\Crm\PublishedLanguage\LeadId;
use Assert\Assertion;
use Ecotone\Modelling\Attribute\TargetIdentifier;

/**
 * The qualified lead becomes a party: Party is asked to register its prospect under `LeadId::partyItBecomes()`, and once
 * it answers the opportunity is opened under `LeadId::opportunityItOpens()`.
 */
final readonly class ConvertLead
{
    public function __construct(
        #[TargetIdentifier]
        public LeadId $leadId,
        public ProposedOpportunity $opportunity,
        public \DateTimeImmutable $convertedAt,
    ) {
        Assertion::same($convertedAt->getOffset(), 0, 'A lead is converted at a moment in UTC');
    }
}
