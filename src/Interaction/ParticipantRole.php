<?php

declare(strict_types=1);

namespace ArchIM\Crm\Interaction;

/** How a party other than the one the interaction is about took part in it. */
enum ParticipantRole: string
{
    case ORGANIZER = 'organizer';
    case PARTICIPANT = 'participant';
}
