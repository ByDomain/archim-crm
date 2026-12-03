<?php

declare(strict_types=1);

namespace ArchIM\Crm\PublishedLanguage\Distributed;

/**
 * Where Party's answers to CRM's commands arrive (ADR 0012): commands to CRM's deployment, `service` `crm`, addressed
 * with `reply.target.*` headers. Their payload is Party's `party.command_outcome`.
 */
final class CrmReplies
{
    public const string SERVICE = 'crm';
    /** The answer to the registration of the party a lead becomes; target `leadId`. */
    public const string LEAD_PARTY_REGISTERED = 'crm.lead.party_registered';
    /** The answer to giving the party of a won opportunity the role of a client; target `opportunityId`. */
    public const string OPPORTUNITY_CLIENT_ROLE = 'crm.opportunity.client_role';
}
