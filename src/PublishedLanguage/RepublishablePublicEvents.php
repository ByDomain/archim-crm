<?php

declare(strict_types=1);

namespace ArchIM\Crm\PublishedLanguage;

/**
 * The public events of CRM a consumer deployed later may have re-published to it (ADR 0010), part of CRM's published
 * language. Every public event of CRM is a fact that builds state, so all of them may be re-published; `ContractTest`
 * keeps the list in step with the schemas.
 */
final class RepublishablePublicEvents
{
    public const array PUBLIC_EVENTS = [
        PublicEvent\InteractionRecorded::PUBLIC_NAME,
        PublicEvent\InteractionAmended::PUBLIC_NAME,
        PublicEvent\InteractionRetracted::PUBLIC_NAME,
        PublicEvent\ConsentGiven::PUBLIC_NAME,
        PublicEvent\ConsentWithdrawn::PUBLIC_NAME,
        PublicEvent\OpportunityOpened::PUBLIC_NAME,
        PublicEvent\OpportunityMoved::PUBLIC_NAME,
        PublicEvent\OpportunityPlanRevised::PUBLIC_NAME,
        PublicEvent\OpportunityWon::PUBLIC_NAME,
        PublicEvent\OpportunityLost::PUBLIC_NAME,
        PublicEvent\LeadConverted::PUBLIC_NAME,
    ];
}
