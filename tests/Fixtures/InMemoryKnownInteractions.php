<?php

declare(strict_types=1);

namespace ArchIM\Crm\Fixtures;

use ArchIM\Crm\Interaction\KnownInteractions;
use ArchIM\Crm\PublishedLanguage\InteractionId;
use ArchIM\Crm\PublishedLanguage\PartyId;

/** The interactions CRM knows, for model tests. */
final class InMemoryKnownInteractions implements KnownInteractions
{
    /** @var array<string, string> interaction => the party it is about */
    private array $about = [];

    public function know(InteractionId $interaction, PartyId $about): void
    {
        $this->about[(string) $interaction] = (string) $about;
    }

    public function isAbout(InteractionId $interaction, PartyId $party): bool
    {
        return ($this->about[(string) $interaction] ?? null) === (string) $party;
    }
}
