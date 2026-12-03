<?php

declare(strict_types=1);

namespace ArchIM\Crm\Infrastructure\Converter;

use ArchIM\Crm\Consent\ConsentChannel;
use ArchIM\Crm\Consent\ConsentPurpose;
use ArchIM\Crm\Consent\ConsentSource;
use ArchIM\Crm\Consent\ConsentTerms;
use ArchIM\Crm\Consent\LegalBasis;
use ArchIM\Crm\Consent\SourceKind;
use ArchIM\Crm\Event\ConsentGiven;
use ArchIM\Crm\Event\ConsentWithdrawn;
use ArchIM\Crm\PublishedLanguage\ConsentId;
use ArchIM\Crm\PublishedLanguage\PartyId;
use ArchIM\PersonalData\PersonalDataKeys;
use ArchIM\PersonalData\PersonalDataSeal;
use Ecotone\Messaging\Attribute\Converter;

/**
 * Hand-written converters of the events of the `crm_consent` stream. The detail of the source is sealed with the
 * person's key (`PersonalDataSeal`, ADR 0011); once the key is forgotten the source reads as erased
 * (`ConsentSource::$erased`) and still says its kind. The purpose, channel, legal basis and validity stay plain: they
 * prove what was consented to and when.
 */
final readonly class ConsentEventConverters
{
    private PersonalDataSeal $seal;

    public function __construct(PersonalDataKeys $keys)
    {
        $this->seal = new PersonalDataSeal($keys);
    }

    #[Converter]
    public function fromGiven(ConsentGiven $event): array
    {
        $terms = $event->terms;

        return [
            ...self::of($event->consentId, $event->person, $event->purpose, $event->channel),
            'legalBasis' => $terms->legalBasis->value,
            'validFrom' => StoredValues::date($terms->validFrom),
            'validUntil' => $terms->validUntil === null ? null : StoredValues::date($terms->validUntil),
            'sourceKind' => (string) $terms->source->kind,
            'sourceDetail' => $this->seal->seal($event->person, ['detail' => $terms->source->detail]),
            'givenAt' => StoredValues::date($event->givenAt),
        ];
    }

    #[Converter]
    public function toGiven(array $event): ConsentGiven
    {
        $person = PartyId::ofString($event['person']);
        $detail = $this->seal->open($person, $event['sourceDetail']);

        return new ConsentGiven(
            ConsentId::ofString($event['consentId']),
            $person,
            ConsentPurpose::of($event['purpose']),
            ConsentChannel::of($event['channel']),
            new ConsentTerms(
                LegalBasis::from($event['legalBasis']),
                StoredValues::toDate($event['validFrom']),
                $event['validUntil'] === null ? null : StoredValues::toDate($event['validUntil']),
                new ConsentSource(SourceKind::of($event['sourceKind']), $detail['detail'] ?? '', erased: $detail === null),
            ),
            StoredValues::toDate($event['givenAt']),
        );
    }

    #[Converter]
    public function fromWithdrawn(ConsentWithdrawn $event): array
    {
        return [...self::of($event->consentId, $event->person, $event->purpose, $event->channel), 'withdrawnAt' => StoredValues::date($event->withdrawnAt)];
    }

    #[Converter]
    public function toWithdrawn(array $event): ConsentWithdrawn
    {
        return new ConsentWithdrawn(
            ConsentId::ofString($event['consentId']),
            PartyId::ofString($event['person']),
            ConsentPurpose::of($event['purpose']),
            ConsentChannel::of($event['channel']),
            StoredValues::toDate($event['withdrawnAt']),
        );
    }

    /** @return array<string, string> */
    private static function of(ConsentId $consent, PartyId $person, ConsentPurpose $purpose, ConsentChannel $channel): array
    {
        return ['consentId' => (string) $consent, 'person' => (string) $person, 'purpose' => (string) $purpose, 'channel' => (string) $channel];
    }
}
