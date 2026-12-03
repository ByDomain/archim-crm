<?php

declare(strict_types=1);

namespace ArchIM\Crm\Event;

use ArchIM\Crm\PublishedLanguage\OpportunityId;
use ArchIM\Crm\PublishedLanguage\PartyId;
use Ecotone\Modelling\Attribute\NamedEvent;

/** Party refused to give the party of the won opportunity the role of a client, for `reason`. */
#[NamedEvent(self::NAME)]
final readonly class OpportunityClientRoleRefused
{
    public const string NAME = 'crm.opportunity_client_role_refused';

    public function __construct(
        public OpportunityId $opportunityId,
        public PartyId $party,
        public string $reason,
    ) {}
}
