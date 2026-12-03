<?php

declare(strict_types=1);

namespace ArchIM\Crm\Event;

use ArchIM\Crm\Lead\DisqualificationReason;
use ArchIM\Crm\PublishedLanguage\LeadId;
use Ecotone\Modelling\Attribute\NamedEvent;

#[NamedEvent(self::NAME)]
final readonly class LeadDisqualified
{
    public const string NAME = 'crm.lead_disqualified';

    public function __construct(
        public LeadId $leadId,
        public DisqualificationReason $reason,
        public \DateTimeImmutable $disqualifiedAt,
    ) {}
}
