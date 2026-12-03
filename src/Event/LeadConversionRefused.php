<?php

declare(strict_types=1);

namespace ArchIM\Crm\Event;

use ArchIM\Crm\PublishedLanguage\LeadId;
use Ecotone\Modelling\Attribute\NamedEvent;

/** Party refused to register the party the lead becomes, for `reason`; the lead is qualified again. */
#[NamedEvent(self::NAME)]
final readonly class LeadConversionRefused
{
    public const string NAME = 'crm.lead_conversion_refused';

    public function __construct(
        public LeadId $leadId,
        public string $reason,
    ) {}
}
