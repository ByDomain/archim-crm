<?php

declare(strict_types=1);

namespace ArchIM\Crm\Infrastructure\Converter;

use ArchIM\Crm\Event;
use ArchIM\Crm\Fixtures\Leads;
use ArchIM\Crm\Lead\DisqualificationReason;
use ArchIM\Crm\Lead\Prospect;
use ArchIM\Crm\PublishedLanguage\LeadId;
use ArchIM\Crm\PublishedLanguage\PartyId;
use ArchIM\PersonalData\InMemoryPersonalDataKeys;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class LeadEventConvertersTest extends TestCase
{
    #[Test]
    public function every_event_reads_back_whole_with_the_prospect_and_the_opportunity_s_text_sealed(): void
    {
        $converters = new LeadEventConverters(new InMemoryPersonalDataKeys());
        $lead = LeadId::random();
        $prospect = $lead->partyItBecomes();
        $known = PartyId::random();
        $at = new \DateTimeImmutable(Leads::AT);

        foreach ([
            [new Event\LeadCaptured($lead, $prospect, Prospect::person('Ewelina', 'Nowak'), $at), 'Captured'],
            [new Event\LeadCaptured($lead, $prospect, Prospect::organization('Nowak i Synowie'), $at), 'Captured'],
            [new Event\LeadQualified($lead, $at), 'Qualified'],
            [new Event\LeadDisqualified($lead, DisqualificationReason::of('no-budget'), $at), 'Disqualified'],
            [new Event\LeadConversionRequested($lead, $prospect, Prospect::person('Ewelina', 'Nowak'), Leads::proposed(), $at), 'ConversionRequested'],
            [new Event\LeadConverted($lead, $prospect, true, true, Leads::proposed(), $lead->opportunityItOpens(), $at), 'Converted'],
            [new Event\LeadConverted($lead, $known, false, false, Leads::proposed(step: null), $lead->opportunityItOpens(), $at), 'Converted'],
            [new Event\LeadConversionRefused($lead, 'Unknown role name: king'), 'ConversionRefused'],
            [new Event\LeadPersonalDataErased($lead, $prospect, $at), 'PersonalDataErased'],
        ] as [$event, $name]) {
            $stored = json_encode($converters->{'from' . $name}($event), \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE);
            // markers of at least five characters: a shorter one, such as "Ewa", turns up in random base64 now and then
            foreach (['Ewelina', 'Nowak', 'Długopisy', 'ofertę'] as $personal) {
                self::assertStringNotContainsString($personal, $stored, $name);
            }
            self::assertEquals($event, $converters->{'to' . $name}(json_decode($stored, true, flags: \JSON_THROW_ON_ERROR)), $name);
        }
    }

    #[Test]
    public function once_the_key_is_forgotten_the_prospect_reads_as_erased_keeping_its_kind(): void
    {
        $keys = new InMemoryPersonalDataKeys();
        $converters = new LeadEventConverters($keys);
        $lead = LeadId::random();
        $requested = new Event\LeadConversionRequested($lead, $lead->partyItBecomes(), Prospect::organization('ACME sp. z o.o.'), Leads::proposed(), new \DateTimeImmutable(Leads::AT));
        $stored = json_decode(json_encode($converters->fromConversionRequested($requested), \JSON_THROW_ON_ERROR), true, flags: \JSON_THROW_ON_ERROR);

        $keys->forget($lead->partyItBecomes());
        $read = $converters->toConversionRequested($stored);

        self::assertEquals(Prospect::erased('organization'), $read->prospect);
        self::assertTrue($read->opportunity->title->erased);
        self::assertSame('12000', $read->opportunity->plan->expectedValue->value());
    }

    #[Test]
    public function a_stored_date_in_another_shape_is_refused(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Not a stored date: 2026-11-26 09:00');

        StoredValues::toDate('2026-11-26 09:00');
    }
}
