<?php

declare(strict_types=1);

namespace ArchIM\Crm\Lead;

/** Where a lead is: captured, then qualified or disqualified; a qualified lead is converted, through Party when it registers a party. */
enum LeadStatus: string
{
    case Captured = 'captured';
    case Qualified = 'qualified';
    case Disqualified = 'disqualified';
    /** Waiting for Party to register the party it becomes. */
    case Converting = 'converting';
    case Converted = 'converted';
}
