<?php

declare(strict_types=1);

namespace ArchIM\Crm\Fixtures;

use ArchIM\Crm\Party\KnownParties;
use ArchIM\Crm\PublishedLanguage\PartyId;

/** The parties CRM knows, for model tests. */
final class InMemoryKnownParties implements KnownParties
{
    /** @var array<string, bool> party => is a person */
    private array $known = [];

    /** Persons. */
    public function know(PartyId ...$parties): void
    {
        foreach ($parties as $party) {
            $this->known[(string) $party] = true;
        }
    }

    public function knowOrganization(PartyId ...$parties): void
    {
        foreach ($parties as $party) {
            $this->known[(string) $party] = false;
        }
    }

    public function registeredForLead(PartyId $party, bool $person): void
    {
        $this->known[(string) $party] ??= $person;
    }

    public function isKnown(PartyId $party): bool
    {
        return isset($this->known[(string) $party]);
    }

    public function isPerson(PartyId $party): bool
    {
        return $this->known[(string) $party] ?? false;
    }
}
