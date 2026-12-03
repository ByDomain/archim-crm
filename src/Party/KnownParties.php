<?php

declare(strict_types=1);

namespace ArchIM\Crm\Party;

use ArchIM\Crm\PublishedLanguage\PartyId;

/**
 * CRM's knowledge of the parties Party registered, from Party's public events (`Infrastructure\Party\CrmParties`):
 * eventually consistent, so an interaction or a consent of a party registered a moment ago may be refused until the
 * event arrives. A party Party registered for a lead's conversion is known from Party's answer, before its event.
 */
interface KnownParties
{
    public function isKnown(PartyId $party): bool;

    /** Known and a person: consents are given by persons only. */
    public function isPerson(PartyId $party): bool;

    /** Party answered that it registered `$party` for a lead's conversion; its public event changes nothing then. */
    public function registeredForLead(PartyId $party, bool $person): void;
}
