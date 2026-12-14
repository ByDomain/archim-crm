<?php

declare(strict_types=1);

namespace ArchIM\Crm\Infrastructure;

use ArchIM\Contract\Party\PartyContract;
use ArchIM\Crm\Fixtures\Interactions;
use ArchIM\Crm\Infrastructure\Config\CrmConfig;
use ArchIM\Crm\Infrastructure\Party\CrmParties;
use ArchIM\Crm\Infrastructure\PersonalData\CrmPersonalDataKeys;
use ArchIM\Crm\Interaction;
use ArchIM\Crm\PublishedLanguage\Command\AmendInteraction;
use ArchIM\Crm\PublishedLanguage\Command\RecordInteraction;
use ArchIM\Crm\PublishedLanguage\Command\RetractInteraction;
use ArchIM\Crm\PublishedLanguage\Exception\InteractionNotAllowed;
use ArchIM\Crm\PublishedLanguage\InteractionGateway;
use ArchIM\Crm\PublishedLanguage\InteractionId;
use ArchIM\Crm\PublishedLanguage\PartyId;
use ArchIM\Crm\PublishedLanguage\RepublishablePublicEvents;
use ArchIM\Crm\ReadModel\CrmQueriesGateway;
use ArchIM\Crm\ReadModel\FindTimeline;
use ArchIM\Crm\ReadModel\TimelineEntry;
use ArchIM\Messaging\MessageHeaders;
use ArchIM\Messaging\Outbox\OutboxConfig;
use ArchIM\Messaging\Republication\RepublicationGateway;
use ArchIM\Messaging\Republication\RepublishPublicEvents;
use ArchIM\Testing\JsonSchemaContract;
use Ecotone\Lite\Test\FlowTestSupport;
use Ecotone\Messaging\Conversion\MediaType;
use Ecotone\Modelling\EventBus;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Ramsey\Uuid\Uuid;

/**
 * Interactions on real PostgreSQL (phase 4a): the timelines of parties, the parties CRM knows from Party's events, and
 * the erasure of a person's personal data in CRM (ADR 0011): the subject and notes never reach the event store in plain
 * text, and once Party erases the person they can be read from no stored event, timeline or query.
 */
#[Group('integration')]
final class CrmIntegrationTest extends TestCase
{
    private const string PARTY_SCHEMAS = PartyContract::PUBLIC_EVENTS;
    private const string AT = '2026-11-30T15:00:00+00:00';

    protected function setUp(): void
    {
        CrmDatabase::requireDatabase($this);
        CrmDatabase::clearChannel(OutboxConfig::CHANNEL);
        CrmDatabase::clearChannel(OutboxConfig::REPUBLICATION);
    }

    #[Test]
    public function a_timeline_holds_what_a_party_is_about_and_took_part_in_latest_first(): void
    {
        $ecotone = CrmDatabase::bootstrap();
        [$client, $salesperson] = $this->registered($ecotone, 2);
        $interactions = $ecotone->getGateway(InteractionGateway::class);
        $first = $this->record($ecotone, $client, $salesperson, '2026-11-28T10:00:00+00:00');
        $second = $this->record($ecotone, $client, $salesperson, '2026-11-30T14:05:00+00:00');
        $mistake = $this->record($ecotone, $client, null, '2026-11-29T10:00:00+00:00');
        $interactions->amend(new AmendInteraction($first, Interactions::call($salesperson, subject: 'Wycena wysłana', at: '2026-11-28T10:00:00+00:00', kind: 'email'), new \DateTimeImmutable(self::AT)));
        $interactions->retract(new RetractInteraction($mistake, new \DateTimeImmutable(self::AT)));

        $timeline = $this->timeline($ecotone, $client);
        self::assertSame([[(string) $second, 'call', 'Oferta na długopisy'], [(string) $first, 'email', 'Wycena wysłana']], array_map(static fn(TimelineEntry $entry): array => [(string) $entry->interactionId, $entry->kind, $entry->subject], $timeline), 'latest first; amended; retracted gone');
        self::assertSame('Klient prosi o wycenę 500 sztuk', $timeline[0]->notes);
        self::assertSame([(string) $second, (string) $first], array_map(static fn(TimelineEntry $entry): string => (string) $entry->interactionId, $this->timeline($ecotone, $salesperson)), 'on the timeline of a participant too');
        self::assertSame([(string) $first], array_map(static fn(TimelineEntry $entry): string => (string) $entry->interactionId, $ecotone->getGateway(CrmQueriesGateway::class)->timeline(new FindTimeline($client, 10, new \DateTimeImmutable('2026-11-30T00:00:00+00:00')))), 'before a moment');
    }

    /** One interaction by its id, as it is now: amended, or retracted and still told as such. */
    #[Test]
    public function an_interaction_is_read_by_its_id_retracted_too(): void
    {
        $ecotone = CrmDatabase::bootstrap();
        [$client, $salesperson] = $this->registered($ecotone, 2);
        $interactions = $ecotone->getGateway(InteractionGateway::class);
        $queries = $ecotone->getGateway(CrmQueriesGateway::class);
        $kept = $this->record($ecotone, $client, $salesperson, '2026-11-28T10:00:00+00:00');
        $mistake = $this->record($ecotone, $client, null, '2026-11-29T10:00:00+00:00');
        $interactions->amend(new AmendInteraction($kept, Interactions::call($salesperson, subject: 'Wycena wysłana', at: '2026-11-28T10:00:00+00:00', kind: 'email'), new \DateTimeImmutable(self::AT)));
        $interactions->retract(new RetractInteraction($mistake, new \DateTimeImmutable(self::AT)));

        $read = $queries->interaction($kept);
        self::assertNotNull($read);
        self::assertFalse($read->retracted);
        // participants as stored: each a party and its role, whatever the order of the keys
        self::assertEquals([(string) $kept, (string) $client, 'email', 'Wycena wysłana', [['party' => (string) $salesperson, 'role' => 'organizer']]], [(string) $read->interaction->interactionId, (string) $read->interaction->about, $read->interaction->kind, $read->interaction->subject, $read->interaction->participants]);
        self::assertTrue($queries->interaction($mistake)?->retracted, 'retracted, and still read');
        self::assertNull($queries->interaction(InteractionId::random()), 'none under another id');
    }

    #[Test]
    public function an_interaction_with_a_party_crm_has_not_heard_of_is_refused_until_its_registration_arrives(): void
    {
        $ecotone = CrmDatabase::bootstrap();
        $client = PartyId::random();

        try {
            $this->record($ecotone, $client, null, self::AT);
            self::fail('Party\'s event has not arrived yet');
        } catch (InteractionNotAllowed) {
        }
        $this->deliver($ecotone, CrmParties::ORGANIZATION_REGISTERED, $client, 1);

        $this->record($ecotone, $client, null, self::AT);
        $this->addToAssertionCount(1);
    }

    #[Test]
    public function an_erased_person_s_subject_and_notes_cannot_be_read_from_any_stored_event_timeline_or_query(): void
    {
        $ecotone = CrmDatabase::bootstrap();
        [$person, $other, $salesperson] = $this->registered($ecotone, 3);
        $unique = bin2hex(random_bytes(6));
        $about = $this->record($ecotone, $person, $salesperson, self::AT, 'Rozmowa ' . $unique);
        $untouched = $this->record($ecotone, $other, $salesperson, self::AT, 'Rozmowa ' . $unique);
        self::assertStringNotContainsString($unique, CrmDatabase::storedEventsOf(Interaction::STREAM, (string) $about), 'sealed in the event store');

        $this->deliver($ecotone, CrmParties::PERSONAL_DATA_ERASED, $person, 7, ['erasedAt' => '2026-12-01T09:00:00+00:00']);

        self::assertFalse(CrmDatabase::connection()->fetchOne('SELECT 1 FROM ' . CrmPersonalDataKeys::TABLE . ' WHERE party_id = ?', [(string) $person]), 'the key is forgotten');
        self::assertSame([[null, null]], array_map(static fn(TimelineEntry $entry): array => [$entry->subject, $entry->notes], $this->timeline($ecotone, $person)), 'cleared from the timeline; the interaction stays');
        self::assertSame('Rozmowa ' . $unique, $this->timeline($ecotone, $other)[0]->subject, 'another person\'s interaction is untouched');
        $ecotone->getGateway(RepublicationGateway::class)->republish(new RepublishPublicEvents('reporting', RepublishablePublicEvents::PUBLIC_EVENTS));
        self::assertNotSame([], array_filter(CrmDatabase::waitingIn(OutboxConfig::REPUBLICATION), static fn(array $message): bool => $message['payload']['id'] === (string) $about), 'the stored events still read, as erased');
        CrmDatabase::clearChannel(OutboxConfig::REPUBLICATION);

        $ecotone->getGateway(InteractionGateway::class)->amend(new AmendInteraction($about, Interactions::call($salesperson, subject: 'Nowy temat'), new \DateTimeImmutable(self::AT)));
        self::assertSame('Nowy temat', $this->timeline($ecotone, $person)[0]->subject, 'given again after the erasure, under a new key');
        self::assertNotFalse(CrmDatabase::connection()->fetchOne('SELECT 1 FROM ' . CrmPersonalDataKeys::TABLE . ' WHERE party_id = ?', [(string) $person]));
        self::assertStringNotContainsString('Nowy temat', CrmDatabase::storedEventsOf(Interaction::STREAM, (string) $about));
        self::assertNotNull($untouched);
    }

    /** Party accepts data given again after an erasure (ADR 0008); a repeated erasure must not destroy it. */
    #[Test]
    public function only_an_erasure_of_a_later_version_erases_again(): void
    {
        $ecotone = CrmDatabase::bootstrap();
        [$person] = $this->registered($ecotone, 1);
        $interaction = $this->record($ecotone, $person, null, self::AT, 'Przed usunięciem');
        $this->deliver($ecotone, CrmParties::PERSONAL_DATA_ERASED, $person, 5, ['erasedAt' => '2026-12-01T09:00:00+00:00']);
        $interactions = $ecotone->getGateway(InteractionGateway::class);
        $interactions->amend(new AmendInteraction($interaction, Interactions::call(subject: 'Podane ponownie'), new \DateTimeImmutable(self::AT)));

        $this->deliver($ecotone, CrmParties::PERSONAL_DATA_ERASED, $person, 5, ['erasedAt' => '2026-12-01T09:00:00+00:00']);
        $this->deliver($ecotone, CrmParties::PERSONAL_DATA_ERASED, $person, 3, ['erasedAt' => '2026-12-01T09:00:00+00:00']);

        self::assertSame('Podane ponownie', $this->timeline($ecotone, $person)[0]->subject, 'the same erasure re-delivered under a new event id, or an older one, changes nothing');
        self::assertNotFalse(CrmDatabase::connection()->fetchOne('SELECT 1 FROM ' . CrmPersonalDataKeys::TABLE . ' WHERE party_id = ?', [(string) $person]), 'the new key is kept');

        $this->deliver($ecotone, CrmParties::PERSONAL_DATA_ERASED, $person, 9, ['erasedAt' => '2026-12-02T09:00:00+00:00']);

        self::assertNull($this->timeline($ecotone, $person)[0]->subject, 'a later erasure erases again');
    }

    #[Test]
    public function an_erasure_arriving_before_the_registration_is_not_applied_again_with_it(): void
    {
        $ecotone = CrmDatabase::bootstrap();
        $person = PartyId::random();
        $this->deliver($ecotone, CrmParties::PERSONAL_DATA_ERASED, $person, 4, ['erasedAt' => '2026-12-01T09:00:00+00:00']);
        $this->deliver($ecotone, CrmParties::PERSON_REGISTERED, $person, 1);
        $this->record($ecotone, $person, null, self::AT, 'Po usunięciu');

        $this->deliver($ecotone, CrmParties::PERSONAL_DATA_ERASED, $person, 4, ['erasedAt' => '2026-12-01T09:00:00+00:00']);

        self::assertSame('Po usunięciu', $this->timeline($ecotone, $person)[0]->subject);
    }

    #[Test]
    public function a_subject_that_reads_like_an_erased_one_is_kept(): void
    {
        $ecotone = CrmDatabase::bootstrap();
        [$client] = $this->registered($ecotone, 1);

        $this->record($ecotone, $client, null, self::AT, '[erased]');

        self::assertSame('[erased]', $this->timeline($ecotone, $client)[0]->subject);
    }

    #[Test]
    public function crm_s_history_comes_out_as_it_was_published_without_personal_data(): void
    {
        $ecotone = CrmDatabase::bootstrap();
        [$client] = $this->registered($ecotone, 1);
        $interaction = $this->record($ecotone, $client, null, self::AT);
        $live = array_values(array_filter(CrmDatabase::waitingIn(OutboxConfig::CHANNEL), static fn(array $message): bool => $message['payload']['id'] === (string) $interaction));

        $ecotone->getGateway(RepublicationGateway::class)->republish(new RepublishPublicEvents('reporting', RepublishablePublicEvents::PUBLIC_EVENTS));
        $republished = array_values(array_filter(CrmDatabase::waitingIn(OutboxConfig::REPUBLICATION), static fn(array $message): bool => $message['payload']['id'] === (string) $interaction));

        self::assertCount(1, $live);
        self::assertArrayNotHasKey('subject', $live[0]['payload']);
        unset($live[0]['consumer'], $republished[0]['consumer']);
        self::assertSame($live, $republished);
    }

    /** @return list<PartyId> parties registered in Party, known to CRM */
    private function registered(FlowTestSupport $ecotone, int $count): array
    {
        $parties = [];
        for ($index = 0; $index < $count; ++$index) {
            $this->deliver($ecotone, CrmParties::PERSON_REGISTERED, $parties[] = PartyId::random(), 1);
        }

        return $parties;
    }

    /**
     * As Party's deployment sends it: the payload of the first example of its schema, for the party.
     *
     * @param array<string, mixed> $fields
     */
    private function deliver(FlowTestSupport $ecotone, string $publicName, PartyId $party, int $version, array $fields = []): void
    {
        $payload = ['id' => (string) $party, 'version' => $version] + $fields + JsonSchemaContract::examples(self::PARTY_SCHEMAS . $publicName . '.json')[0];
        JsonSchemaContract::assertMatches(self::PARTY_SCHEMAS . $publicName . '.json', $payload);
        $ecotone->getGateway(EventBus::class)->publishWithRouting($publicName, json_encode($payload, \JSON_THROW_ON_ERROR), MediaType::APPLICATION_JSON, [
            MessageHeaders::PUBLIC_EVENT_ID => Uuid::uuid4()->toString(),
            MessageHeaders::PUBLIC_EVENT_OCCURRED_AT => time(),
        ]);
        CrmDatabase::drain($ecotone, CrmConfig::PARTY_EVENTS);
    }

    private function record(FlowTestSupport $ecotone, PartyId $about, ?PartyId $organizer, string $at, string $subject = 'Oferta na długopisy'): InteractionId
    {
        $interaction = InteractionId::random();
        $ecotone->getGateway(InteractionGateway::class)->record(new RecordInteraction($interaction, $about, Interactions::call($organizer, $subject, at: (new \DateTimeImmutable($at))->setTimezone(new \DateTimeZone('UTC'))->format(\DATE_ATOM)), new \DateTimeImmutable(self::AT)));

        return $interaction;
    }

    /** @return list<TimelineEntry> */
    private function timeline(FlowTestSupport $ecotone, PartyId $party): array
    {
        return $ecotone->getGateway(CrmQueriesGateway::class)->timeline(new FindTimeline($party));
    }
}
