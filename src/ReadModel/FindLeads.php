<?php

declare(strict_types=1);

namespace ArchIM\Crm\ReadModel;

use ArchIM\Crm\Lead\LeadStatus;

/** Leads, all of them or those in one status. */
final readonly class FindLeads
{
    public function __construct(public ?LeadStatus $status = null) {}
}
