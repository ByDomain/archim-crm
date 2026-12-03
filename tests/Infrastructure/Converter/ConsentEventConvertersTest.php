<?php

declare(strict_types=1);

namespace ArchIM\Crm\Infrastructure\Converter;

use ArchIM\Crm\Event;
use ArchIM\Crm\Fixtures\Consents;
use ArchIM\Crm\PublishedLanguage\PartyId;
use ArchIM\PersonalData\InMemoryPersonalDataKeys;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ConsentEventConvertersTest extends TestCase
{
    #[Test]
    public function a_stored_consent_reads_back_whole_with_the_detail_of_its_source_sealed(): void
    {
        $converters = new ConsentEventConverters(new InMemoryPersonalDataKeys());
        $event = self::given(PartyId::random(), '2027-12-01T10:00:00+00:00');

        $stored = json_encode($converters->fromGiven($event), \JSON_THROW_ON_ERROR);

        self::assertStringNotContainsString('203.0.113.7', $stored);
        self::assertEquals($event, $converters->toGiven(json_decode($stored, true, flags: \JSON_THROW_ON_ERROR)));
        $openEnded = self::given(PartyId::random(), null);
        self::assertEquals($openEnded, $converters->toGiven(json_decode(json_encode($converters->fromGiven($openEnded), \JSON_THROW_ON_ERROR), true, flags: \JSON_THROW_ON_ERROR)));
    }

    #[Test]
    public function once_the_person_s_key_is_forgotten_the_source_reads_as_erased_and_the_terms_stay(): void
    {
        $keys = new InMemoryPersonalDataKeys();
        $converters = new ConsentEventConverters($keys);
        $person = PartyId::random();
        $event = self::given($person, null);
        $stored = json_decode(json_encode($converters->fromGiven($event), \JSON_THROW_ON_ERROR), true, flags: \JSON_THROW_ON_ERROR);

        $keys->forget($person);
        $read = $converters->toGiven($stored)->terms;

        self::assertTrue($read->source->erased);
        self::assertSame('', $read->source->detail);
        self::assertSame('web-form', (string) $read->source->kind);
        self::assertEquals([$event->terms->legalBasis, $event->terms->validFrom], [$read->legalBasis, $read->validFrom]);
    }

    #[Test]
    public function a_withdrawal_reads_back_whole(): void
    {
        $converters = new ConsentEventConverters(new InMemoryPersonalDataKeys());
        $command = Consents::withdrawNewsletter(PartyId::random());
        $event = new Event\ConsentWithdrawn($command->consentId, $command->person, $command->purpose, $command->channel, $command->withdrawnAt);

        self::assertEquals($event, $converters->toWithdrawn(json_decode(json_encode($converters->fromWithdrawn($event), \JSON_THROW_ON_ERROR), true, flags: \JSON_THROW_ON_ERROR)));
    }

    private static function given(PartyId $person, ?string $until): Event\ConsentGiven
    {
        $command = Consents::newsletter($person, until: $until);

        return new Event\ConsentGiven($command->consentId, $command->person, $command->purpose, $command->channel, $command->terms, $command->givenAt);
    }
}
