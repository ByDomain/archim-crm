<?php

declare(strict_types=1);

namespace ArchIM\Crm\Event;

use ArchIM\Crm\PublishedLanguage\LeadId;
use Ecotone\Modelling\Attribute\NamedEvent;

#[NamedEvent(self::NAME)]
final readonly class LeadQualified
{
    public const string NAME = 'crm.lead_qualified';

    public function __construct(
        public LeadId $leadId,
        public \DateTimeImmutable $qualifiedAt,
    ) {}
}
