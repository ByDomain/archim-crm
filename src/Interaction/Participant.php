<?php

declare(strict_types=1);

namespace ArchIM\Crm\Interaction;

use ArchIM\Crm\PublishedLanguage\PartyId;

final readonly class Participant
{
    public function __construct(
        public PartyId $party,
        public ParticipantRole $role,
    ) {}
}
