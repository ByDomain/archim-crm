<?php

declare(strict_types=1);

namespace ArchIM\Crm\Event;

use ArchIM\Crm\PublishedLanguage\InteractionId;
use ArchIM\Crm\PublishedLanguage\PartyId;
use Ecotone\Modelling\Attribute\NamedEvent;

#[NamedEvent(self::NAME)]
final readonly class InteractionRetracted
{
    public const string NAME = 'crm.interaction_retracted';

    public function __construct(
        public InteractionId $interactionId,
        public PartyId $about,
        public \DateTimeImmutable $retractedAt,
    ) {}
}
