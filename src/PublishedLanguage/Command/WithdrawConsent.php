<?php

declare(strict_types=1);

namespace ArchIM\Crm\PublishedLanguage\Command;

use ArchIM\Crm\Consent\ConsentChannel;
use ArchIM\Crm\Consent\ConsentPurpose;
use ArchIM\Crm\PublishedLanguage\ConsentId;
use ArchIM\Crm\PublishedLanguage\PartyId;
use Assert\Assertion;
use Ecotone\Modelling\Attribute\TargetIdentifier;

/** The person withdraws the consent from `withdrawnAt` on; its history stays. Withdrawing it again changes nothing. */
final readonly class WithdrawConsent
{
    #[TargetIdentifier]
    public ConsentId $consentId;

    public function __construct(
        public PartyId $person,
        public ConsentPurpose $purpose,
        public ConsentChannel $channel,
        public \DateTimeImmutable $withdrawnAt,
    ) {
        Assertion::same($withdrawnAt->getOffset(), 0, 'A consent is withdrawn at a moment in UTC');
        $this->consentId = ConsentId::of($person, $purpose, $channel);
    }
}
