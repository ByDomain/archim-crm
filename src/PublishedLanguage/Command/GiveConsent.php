<?php

declare(strict_types=1);

namespace ArchIM\Crm\PublishedLanguage\Command;

use ArchIM\Crm\Consent\ConsentChannel;
use ArchIM\Crm\Consent\ConsentPurpose;
use ArchIM\Crm\Consent\ConsentTerms;
use ArchIM\Crm\PublishedLanguage\ConsentId;
use ArchIM\Crm\PublishedLanguage\PartyId;
use Assert\Assertion;
use Ecotone\Modelling\Attribute\TargetIdentifier;

/**
 * The person allows communication for the purpose through the channel, on the terms. Given again with other terms, the
 * new terms apply from their `validFrom`; given again with the same terms, nothing changes.
 */
final readonly class GiveConsent
{
    #[TargetIdentifier]
    public ConsentId $consentId;

    public function __construct(
        public PartyId $person,
        public ConsentPurpose $purpose,
        public ConsentChannel $channel,
        public ConsentTerms $terms,
        public \DateTimeImmutable $givenAt,
    ) {
        Assertion::same($givenAt->getOffset(), 0, 'A consent is given at a moment in UTC');
        $this->consentId = ConsentId::of($person, $purpose, $channel);
    }
}
