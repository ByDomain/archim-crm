<?php

declare(strict_types=1);

namespace ArchIM\Crm\PublishedLanguage\Command;

use ArchIM\Crm\Interaction\InteractionContent;
use ArchIM\Crm\PublishedLanguage\InteractionId;
use ArchIM\Crm\PublishedLanguage\PartyId;
use Assert\Assertion;

/** An interaction about `about`, on its timeline and on the timelines of its participants. */
final readonly class RecordInteraction
{
    public function __construct(
        public InteractionId $interactionId,
        public PartyId $about,
        public InteractionContent $content,
        public \DateTimeImmutable $recordedAt,
    ) {
        Assertion::same($recordedAt->getOffset(), 0, 'An interaction is recorded at a moment in UTC');
    }
}
