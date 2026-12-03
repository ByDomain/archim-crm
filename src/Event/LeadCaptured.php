<?php

declare(strict_types=1);

namespace ArchIM\Crm\Event;

use ArchIM\Crm\Lead\Prospect;
use ArchIM\Crm\PublishedLanguage\LeadId;
use ArchIM\Crm\PublishedLanguage\PartyId;
use Ecotone\Modelling\Attribute\NamedEvent;

/** The prospect is sealed with the key of `prospectId`, the party the lead becomes. */
#[NamedEvent(self::NAME)]
final readonly class LeadCaptured
{
    public const string NAME = 'crm.lead_captured';

    public function __construct(
        public LeadId $leadId,
        public PartyId $prospectId,
        public Prospect $prospect,
        public \DateTimeImmutable $capturedAt,
    ) {}
}
