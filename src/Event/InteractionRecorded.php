<?php

declare(strict_types=1);

namespace ArchIM\Crm\Event;

use ArchIM\Crm\Interaction\InteractionContent;
use ArchIM\Crm\PublishedLanguage\InteractionId;
use ArchIM\Crm\PublishedLanguage\PartyId;
use Ecotone\Modelling\Attribute\NamedEvent;

/** Stored with the subject and the notes sealed with the key of `about` (ADR 0011). */
#[NamedEvent(self::NAME)]
final readonly class InteractionRecorded
{
    public const string NAME = 'crm.interaction_recorded';

    public function __construct(
        public InteractionId $interactionId,
        public PartyId $about,
        public InteractionContent $content,
        public \DateTimeImmutable $recordedAt,
    ) {}
}
