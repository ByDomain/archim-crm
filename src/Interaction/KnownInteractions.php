<?php

declare(strict_types=1);

namespace ArchIM\Crm\Interaction;

use ArchIM\Crm\PublishedLanguage\InteractionId;
use ArchIM\Crm\PublishedLanguage\PartyId;

/** The interactions CRM recorded, from its timelines: an opportunity is carried out through interactions with its party. */
interface KnownInteractions
{
    /** Recorded, not retracted, and about the party. */
    public function isAbout(InteractionId $interaction, PartyId $party): bool;
}
