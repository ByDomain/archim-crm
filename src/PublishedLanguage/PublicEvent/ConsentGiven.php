<?php

declare(strict_types=1);

namespace ArchIM\Crm\PublishedLanguage\PublicEvent;

use ArchIM\Messaging\FactOfAggregate;
use ArchIM\Messaging\PublicEvent;

/**
 * The consent `id` of the person `party` for `purpose` through `channel`, on `legalBasis`, valid from `validFrom` until
 * `validUntil` (open-ended when null), from a source of `sourceKind`; these terms replace earlier ones of the consent
 * from `validFrom`. In force from `validFrom`, included, until `validUntil`, excluded. The detail of the source is
 * personal data and stays in CRM.
 */
final readonly class ConsentGiven implements PublicEvent
{
    use FactOfAggregate;

    public const string PUBLIC_NAME = 'public.crm.consent_given';

    public function __construct(
        public string $id,
        public int $version,
        public string $party,
        public string $purpose,
        public string $channel,
        public string $legalBasis,
        public \DateTimeImmutable $validFrom,
        public ?\DateTimeImmutable $validUntil,
        public string $sourceKind,
    ) {}

    public static function publicName(): string
    {
        return self::PUBLIC_NAME;
    }
}
