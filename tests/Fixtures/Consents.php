<?php

declare(strict_types=1);

namespace ArchIM\Crm\Fixtures;

use ArchIM\Crm\Consent\ConsentChannel;
use ArchIM\Crm\Consent\ConsentPurpose;
use ArchIM\Crm\Consent\ConsentSource;
use ArchIM\Crm\Consent\ConsentTerms;
use ArchIM\Crm\Consent\LegalBasis;
use ArchIM\Crm\Consent\SourceKind;
use ArchIM\Crm\PublishedLanguage\Command\GiveConsent;
use ArchIM\Crm\PublishedLanguage\Command\WithdrawConsent;
use ArchIM\Crm\PublishedLanguage\PartyId;

/** Consents for tests: a newsletter by email, signed up through a web form. */
final class Consents
{
    public static function newsletter(PartyId $person, string $from = '2026-12-01T10:00:00+00:00', ?string $until = null, string $detail = 'Formularz zapisu, IP 203.0.113.7', LegalBasis $basis = LegalBasis::CONSENT, string $channel = 'email'): GiveConsent
    {
        return new GiveConsent(
            $person,
            ConsentPurpose::of('newsletter'),
            ConsentChannel::of($channel),
            new ConsentTerms($basis, new \DateTimeImmutable($from), $until === null ? null : new \DateTimeImmutable($until), new ConsentSource(SourceKind::of('web-form'), $detail)),
            new \DateTimeImmutable($from),
        );
    }

    public static function withdrawNewsletter(PartyId $person, string $at = '2026-12-15T08:30:00+00:00', string $channel = 'email'): WithdrawConsent
    {
        return new WithdrawConsent($person, ConsentPurpose::of('newsletter'), ConsentChannel::of($channel), new \DateTimeImmutable($at));
    }
}
