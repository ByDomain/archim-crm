<?php

declare(strict_types=1);

namespace ArchIM\Crm\PublishedLanguage\Command;

use ArchIM\Crm\Interaction\InteractionContent;
use ArchIM\Crm\PublishedLanguage\InteractionId;
use Assert\Assertion;
use Ecotone\Modelling\Attribute\TargetIdentifier;

/** The whole content corrected; whom the interaction is about does not change. */
final readonly class AmendInteraction
{
    public function __construct(
        #[TargetIdentifier]
        public InteractionId $interactionId,
        public InteractionContent $content,
        public \DateTimeImmutable $amendedAt,
    ) {
        Assertion::same($amendedAt->getOffset(), 0, 'An interaction is amended at a moment in UTC');
    }
}
