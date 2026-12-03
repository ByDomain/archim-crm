<?php

declare(strict_types=1);

namespace ArchIM\Crm\Lead;

use ArchIM\Crm\Event\LeadConverted;
use ArchIM\Crm\Party\KnownParties;
use ArchIM\Crm\PublishedLanguage\Command\OpenOpportunity;
use ArchIM\Crm\PublishedLanguage\OpportunityGateway;
use Ecotone\Messaging\Attribute\Parameter\Reference;
use Ecotone\Modelling\Attribute\EventHandler;

/**
 * A converted lead opens its opportunity, in the transaction of the conversion. A lead `LeadConverted` once, so the
 * opportunity is opened once however often Party's answer comes. A party Party registered for it is known to CRM from
 * that answer, before Party's public event of it arrives.
 */
final class LeadConversion
{
    #[EventHandler(listenTo: LeadConverted::NAME, endpointId: 'crm.lead.open_opportunity')]
    public function openOpportunity(LeadConverted $event, #[Reference] KnownParties $parties, #[Reference] OpportunityGateway $opportunities): void
    {
        if ($event->registered) {
            $parties->registeredForLead($event->party, $event->person);
        }
        $opportunities->open(new OpenOpportunity($event->opportunityId, $event->party, $event->opportunity->title, $event->opportunity->stage, $event->opportunity->plan, $event->convertedAt));
    }
}
