<?php

declare(strict_types=1);

namespace ArchIM\Crm\Infrastructure\PublicEvent;

use ArchIM\Crm\Consent;
use ArchIM\Crm\Interaction;
use ArchIM\Crm\Lead;
use ArchIM\Crm\Opportunity;
use ArchIM\Crm\PublishedLanguage\RepublishablePublicEvents;
use ArchIM\Messaging\Republication\RepublishableHistory;

/** CRM's history for a consumer deployed after CRM published (ADR 0010). The runtime registers `republishable()`. */
final class CrmHistory
{
    public static function republishable(): RepublishableHistory
    {
        return new RepublishableHistory([Interaction::STREAM, Consent::STREAM, Opportunity::STREAM, Lead::STREAM], new CrmPublicEventTranslator(), RepublishablePublicEvents::PUBLIC_EVENTS);
    }
}
