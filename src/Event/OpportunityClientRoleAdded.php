<?php

declare(strict_types=1);

namespace ArchIM\Crm\Event;

use ArchIM\Crm\PublishedLanguage\OpportunityId;
use ArchIM\Crm\PublishedLanguage\PartyId;
use Ecotone\Modelling\Attribute\NamedEvent;

/** Party answered that the party of the won opportunity is a client. */
#[NamedEvent(self::NAME)]
final readonly class OpportunityClientRoleAdded
{
    public const string NAME = 'crm.opportunity_client_role_added';

    public function __construct(
        public OpportunityId $opportunityId,
        public PartyId $party,
    ) {}
}
