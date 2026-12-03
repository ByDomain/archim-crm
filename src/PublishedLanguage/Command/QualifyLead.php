<?php

declare(strict_types=1);

namespace ArchIM\Crm\PublishedLanguage\Command;

use ArchIM\Crm\PublishedLanguage\LeadId;
use Assert\Assertion;
use Ecotone\Modelling\Attribute\TargetIdentifier;

/** The lead is worth converting; qualifying it again changes nothing. */
final readonly class QualifyLead
{
    public function __construct(
        #[TargetIdentifier]
        public LeadId $leadId,
        public \DateTimeImmutable $qualifiedAt,
    ) {
        Assertion::same($qualifiedAt->getOffset(), 0, 'A lead is qualified at a moment in UTC');
    }
}
