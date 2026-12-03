<?php

declare(strict_types=1);

namespace ArchIM\Crm\Lead;

use ArchIM\Crm\Opportunity\OpportunityPlan;
use ArchIM\Crm\Opportunity\OpportunityTitle;
use ArchIM\Crm\Opportunity\StageName;

/** The opportunity a lead opens once converted: given with the conversion, opened when the party is known. */
final readonly class ProposedOpportunity
{
    public function __construct(
        public OpportunityTitle $title,
        public StageName $stage,
        public OpportunityPlan $plan,
    ) {}
}
