<?php

declare(strict_types=1);

namespace ArchIM\Crm\ReadModel;

use ArchIM\Crm\PublishedLanguage\ConsentId;

/**
 * A consent as it was given once: its terms, in force from `validFrom`, included, until the earlier of `validUntil` and
 * `endsAt`, both excluded; `endedBy` says whether it was `replaced` by other terms or `withdrawn`.
 * `sourceDetail` is null once the person was erased; the kind of the source stays.
 */
final readonly class ConsentGrant
{
    public function __construct(
        public ConsentId $consentId,
        public string $purpose,
        public string $channel,
        public string $legalBasis,
        public \DateTimeImmutable $validFrom,
        public ?\DateTimeImmutable $validUntil,
        public ?\DateTimeImmutable $endsAt,
        public ?string $endedBy,
        public string $sourceKind,
        public ?string $sourceDetail,
        public \DateTimeImmutable $givenAt,
    ) {}
}
