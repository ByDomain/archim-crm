<?php

declare(strict_types=1);

namespace ArchIM\Crm\ReadModel;

use ArchIM\Crm\Consent\ConsentChannel;
use ArchIM\Crm\Consent\ConsentPurpose;
use ArchIM\Crm\PublishedLanguage\PartyId;
use Assert\Assertion;

/** Whether the person allowed communication for the purpose through the channel at the moment (UTC). */
final readonly class MayCommunicate
{
    public function __construct(
        public PartyId $person,
        public ConsentPurpose $purpose,
        public ConsentChannel $channel,
        public \DateTimeImmutable $at,
    ) {
        Assertion::same($at->getOffset(), 0, 'Communication is checked at a moment in UTC');
    }
}
