<?php

declare(strict_types=1);

namespace ArchIM\Crm\Event;

use ArchIM\Crm\Consent\ConsentChannel;
use ArchIM\Crm\Consent\ConsentPurpose;
use ArchIM\Crm\PublishedLanguage\ConsentId;
use ArchIM\Crm\PublishedLanguage\PartyId;
use Ecotone\Modelling\Attribute\NamedEvent;

#[NamedEvent(self::NAME)]
final readonly class ConsentWithdrawn
{
    public const string NAME = 'crm.consent_withdrawn';

    public function __construct(
        public ConsentId $consentId,
        public PartyId $person,
        public ConsentPurpose $purpose,
        public ConsentChannel $channel,
        public \DateTimeImmutable $withdrawnAt,
    ) {}
}
