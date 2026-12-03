<?php

declare(strict_types=1);

namespace ArchIM\Crm\Fixtures;

use ArchIM\Crm\Interaction\InteractionContent;
use ArchIM\Crm\Interaction\InteractionKind;
use ArchIM\Crm\Interaction\Participant;
use ArchIM\Crm\Interaction\ParticipantRole;
use ArchIM\Crm\PublishedLanguage\PartyId;

/** Contents of interactions for tests: a call organized by a salesperson. */
final class Interactions
{
    public static function call(?PartyId $organizer = null, string $subject = 'Oferta na długopisy', string $notes = 'Klient prosi o wycenę 500 sztuk', string $at = '2026-11-30T14:05:00+00:00', string $kind = 'call'): InteractionContent
    {
        return new InteractionContent(
            InteractionKind::of($kind),
            new \DateTimeImmutable($at),
            $organizer === null ? [] : [new Participant($organizer, ParticipantRole::ORGANIZER)],
            $subject,
            $notes,
        );
    }
}
