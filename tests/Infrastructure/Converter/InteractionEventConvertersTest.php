<?php

declare(strict_types=1);

namespace ArchIM\Crm\Infrastructure\Converter;

use ArchIM\Crm\Event;
use ArchIM\Crm\Fixtures\Interactions;
use ArchIM\Crm\Interaction\InteractionContent;
use ArchIM\Crm\PublishedLanguage\InteractionId;
use ArchIM\Crm\PublishedLanguage\PartyId;
use ArchIM\PersonalData\InMemoryPersonalDataKeys;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class InteractionEventConvertersTest extends TestCase
{
    #[Test]
    public function a_stored_interaction_reads_back_whole_with_its_subject_and_notes_sealed(): void
    {
        $converters = new InteractionEventConverters(new InMemoryPersonalDataKeys());
        $event = new Event\InteractionRecorded(InteractionId::random(), PartyId::random(), Interactions::call(PartyId::random()), new \DateTimeImmutable('2026-11-30T15:00:00.123456+00:00'));

        $stored = json_encode($converters->fromRecorded($event), \JSON_THROW_ON_ERROR);

        self::assertStringNotContainsString('wycenę', $stored);
        self::assertStringNotContainsString('długopisy', $stored);
        self::assertEquals($event, $converters->toRecorded(json_decode($stored, true, flags: \JSON_THROW_ON_ERROR)));
    }

    #[Test]
    public function once_the_person_s_key_is_forgotten_the_subject_and_notes_read_as_erased_and_the_rest_stays(): void
    {
        $keys = new InMemoryPersonalDataKeys();
        $converters = new InteractionEventConverters($keys);
        $about = PartyId::random();
        $event = new Event\InteractionAmended(InteractionId::random(), $about, Interactions::call(PartyId::random()), new \DateTimeImmutable('2026-11-30T15:00:00+00:00'));
        $stored = json_decode(json_encode($converters->fromAmended($event), \JSON_THROW_ON_ERROR), true, flags: \JSON_THROW_ON_ERROR);

        $keys->forget($about);
        $read = $converters->toAmended($stored);

        self::assertTrue($read->content->erased);
        self::assertSame(['', ''], [$read->content->subject, $read->content->notes]);
        self::assertEquals($event->content->participants, $read->content->participants);
        self::assertEquals($event->content->occurredAt, $read->content->occurredAt);
    }

    #[Test]
    public function an_erased_interaction_has_no_subject_or_notes(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new InteractionContent(Interactions::call()->kind, new \DateTimeImmutable('2026-11-30T14:05:00+00:00'), [], 'Temat', '', erased: true);
    }

    #[Test]
    public function a_retraction_reads_back_whole(): void
    {
        $converters = new InteractionEventConverters(new InMemoryPersonalDataKeys());
        $event = new Event\InteractionRetracted(InteractionId::random(), PartyId::random(), new \DateTimeImmutable('2026-11-30T15:00:00+00:00'));

        self::assertEquals($event, $converters->toRetracted(json_decode(json_encode($converters->fromRetracted($event), \JSON_THROW_ON_ERROR), true, flags: \JSON_THROW_ON_ERROR)));
    }
}
