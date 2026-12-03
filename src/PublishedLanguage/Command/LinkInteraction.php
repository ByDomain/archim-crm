<?php

declare(strict_types=1);

namespace ArchIM\Crm\PublishedLanguage\Command;

use ArchIM\Crm\PublishedLanguage\InteractionId;
use ArchIM\Crm\PublishedLanguage\OpportunityId;
use Assert\Assertion;
use Ecotone\Modelling\Attribute\TargetIdentifier;

/** An interaction with the opportunity's party is part of carrying it out; linking it again changes nothing. */
final readonly class LinkInteraction
{
    public function __construct(
        #[TargetIdentifier]
        public OpportunityId $opportunityId,
        public InteractionId $interactionId,
        public \DateTimeImmutable $linkedAt,
    ) {
        Assertion::same($linkedAt->getOffset(), 0, 'An interaction is linked at a moment in UTC');
    }
}
