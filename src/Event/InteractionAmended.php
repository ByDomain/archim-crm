<?php

declare(strict_types=1);

namespace ArchIM\Crm\Event;

use ArchIM\Crm\Interaction\InteractionContent;
use ArchIM\Crm\PublishedLanguage\InteractionId;
use ArchIM\Crm\PublishedLanguage\PartyId;
use Ecotone\Modelling\Attribute\NamedEvent;

/** The whole content corrected; stored as `InteractionRecorded` is. */
#[NamedEvent(self::NAME)]
final readonly class InteractionAmended
{
    public const string NAME = 'crm.interaction_amended';

    public function __construct(
        public InteractionId $interactionId,
        public PartyId $about,
        public InteractionContent $content,
        public \DateTimeImmutable $amendedAt,
    ) {}
}
