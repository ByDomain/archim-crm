<?php

declare(strict_types=1);

namespace ArchIM\Crm;

use ArchIM\Crm\Fixtures\InMemoryKnownParties;
use ArchIM\Crm\Fixtures\Interactions;
use ArchIM\Crm\Interaction\InteractionContent;
use ArchIM\Crm\Interaction\InteractionKind;
use ArchIM\Crm\Interaction\Participant;
use ArchIM\Crm\Interaction\ParticipantRole;
use ArchIM\Crm\PublishedLanguage\Command\AmendInteraction;
use ArchIM\Crm\PublishedLanguage\Command\RecordInteraction;
use ArchIM\Crm\PublishedLanguage\Command\RetractInteraction;
use ArchIM\Crm\PublishedLanguage\Exception\InteractionNotAllowed;
use ArchIM\Crm\PublishedLanguage\InteractionId;
use ArchIM\Crm\PublishedLanguage\PartyId;
use ArchIM\Crm\PublishedLanguage\PublicEvent;
use ArchIM\Messaging\PublicEvent as PublicEventContract;
use Ecotone\Lite\Test\FlowTestSupport;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class InteractionTest extends TestCase
{
    private const string AT = '2026-11-30T15:00:00+00:00';

    private InMemoryKnownParties $parties;

    private PartyId $client;

    private PartyId $salesperson;

    protected function setUp(): void
    {
        $this->parties = new InMemoryKnownParties();
        $this->parties->know($this->client = PartyId::random(), $this->salesperson = PartyId::random());
    }

    #[Test]
    public function an_interaction_is_published_without_its_subject_and_notes(): void
    {
        $ecotone = CrmTestSupport::bootstrap($this->parties);
        $interaction = InteractionId::random();

        CrmTestSupport::interactions($ecotone)->record(new RecordInteraction($interaction, $this->client, Interactions::call($this->salesperson), new \DateTimeImmutable(self::AT)));

        [$recorded, $public] = self::recorded($ecotone);
        self::assertEquals([new Event\InteractionRecorded($interaction, $this->client, Interactions::call($this->salesperson), new \DateTimeImmutable(self::AT))], $recorded);
        self::assertEquals([new PublicEvent\InteractionRecorded((string) $interaction, 1, (string) $this->client, 'call', new \DateTimeImmutable('2026-11-30T14:05:00+00:00'), [['party' => (string) $this->salesperson, 'role' => 'organizer']])], $public);
    }

    #[Test]
    public function an_interaction_is_only_about_and_with_parties_crm_knows(): void
    {
        $interactions = CrmTestSupport::interactions(CrmTestSupport::bootstrap($this->parties));

        $this->assertRefused(fn() => $interactions->record(new RecordInteraction(InteractionId::random(), PartyId::random(), Interactions::call(), new \DateTimeImmutable(self::AT))), 'is not known to CRM');
        $this->assertRefused(fn() => $interactions->record(new RecordInteraction(InteractionId::random(), $this->client, Interactions::call(PartyId::random()), new \DateTimeImmutable(self::AT))), 'is not known to CRM');
        $this->assertRefused(fn() => $interactions->record(new RecordInteraction(InteractionId::random(), $this->client, Interactions::call($this->client), new \DateTimeImmutable(self::AT))), 'is what the interaction is about, not a participant');
    }

    #[Test]
    public function an_amendment_keeps_whom_the_interaction_is_about_and_a_retraction_is_final(): void
    {
        $ecotone = CrmTestSupport::bootstrap($this->parties);
        $interactions = CrmTestSupport::interactions($ecotone);
        $interaction = InteractionId::random();
        $interactions->record(new RecordInteraction($interaction, $this->client, Interactions::call($this->salesperson), new \DateTimeImmutable(self::AT)));
        $ecotone->getRecordedEvents();

        $interactions->amend(new AmendInteraction($interaction, Interactions::call($this->salesperson, kind: 'meeting'), new \DateTimeImmutable(self::AT)));
        $interactions->retract(new RetractInteraction($interaction, new \DateTimeImmutable(self::AT)));
        $interactions->retract(new RetractInteraction($interaction, new \DateTimeImmutable(self::AT)));

        [, $public] = self::recorded($ecotone);
        self::assertEquals([
            new PublicEvent\InteractionAmended((string) $interaction, 2, (string) $this->client, 'meeting', new \DateTimeImmutable('2026-11-30T14:05:00+00:00'), [['party' => (string) $this->salesperson, 'role' => 'organizer']]),
            new PublicEvent\InteractionRetracted((string) $interaction, 3, (string) $this->client),
        ], $public, 'retracted once');
        $this->assertRefused(fn() => $interactions->amend(new AmendInteraction($interaction, Interactions::call(), new \DateTimeImmutable(self::AT))), 'is retracted');
    }

    #[Test]
    public function an_interaction_happened_at_a_moment_in_utc_with_each_party_once(): void
    {
        foreach ([
            'not UTC' => static fn() => Interactions::call(at: '2026-11-30T15:05:00+01:00'),
            'no subject' => static fn() => Interactions::call(subject: ' '),
            'a party twice' => static fn() => new InteractionContent(InteractionKind::of('call'), new \DateTimeImmutable('2026-11-30T14:05:00+00:00'), [new Participant($party = PartyId::random(), ParticipantRole::ORGANIZER), new Participant($party, ParticipantRole::PARTICIPANT)], 'Temat'),
            'not a kind' => static fn() => InteractionKind::of('Phone Call'),
            'recorded not in UTC' => static fn() => new RecordInteraction(InteractionId::random(), PartyId::random(), Interactions::call(), new \DateTimeImmutable('2026-11-30T16:00:00+01:00')),
            'amended not in UTC' => static fn() => new AmendInteraction(InteractionId::random(), Interactions::call(), new \DateTimeImmutable('2026-11-30T16:00:00+01:00')),
            'retracted not in UTC' => static fn() => new RetractInteraction(InteractionId::random(), new \DateTimeImmutable('2026-11-30T16:00:00+01:00')),
        ] as $case => $content) {
            try {
                $content();
                self::fail('Accepted: ' . $case);
            } catch (\InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    #[Test]
    public function an_amendment_is_with_parties_crm_knows_too(): void
    {
        $interactions = CrmTestSupport::interactions(CrmTestSupport::bootstrap($this->parties));
        $interaction = InteractionId::random();
        $interactions->record(new RecordInteraction($interaction, $this->client, Interactions::call($this->salesperson), new \DateTimeImmutable(self::AT)));

        $this->assertRefused(fn() => $interactions->amend(new AmendInteraction($interaction, Interactions::call(PartyId::random()), new \DateTimeImmutable(self::AT))), 'is not known to CRM');
    }

    #[Test]
    public function participants_are_kept_in_one_order_whatever_order_they_are_given_in(): void
    {
        $first = PartyId::ofString('11111111-1111-4111-8111-111111111111');
        $second = PartyId::ofString('22222222-2222-4222-8222-222222222222');

        $content = new InteractionContent(InteractionKind::of('call'), new \DateTimeImmutable('2026-11-30T14:05:00+00:00'), [new Participant($second, ParticipantRole::PARTICIPANT), new Participant($first, ParticipantRole::ORGANIZER)], 'Temat');

        self::assertSame([(string) $first, (string) $second], array_map(static fn(Participant $participant): string => (string) $participant->party, $content->participants));
    }

    private function assertRefused(callable $change, string $because): void
    {
        try {
            $change();
            self::fail('Allowed, expected: ' . $because);
        } catch (InteractionNotAllowed $exception) {
            self::assertStringContainsString($because, $exception->getMessage());
        }
    }

    /** @return array{list<object>, list<PublicEventContract>} private and public events, read once */
    private static function recorded(FlowTestSupport $ecotone): array
    {
        $events = $ecotone->getRecordedEvents();

        return [
            array_values(array_filter($events, static fn(object $event): bool => !$event instanceof PublicEventContract)),
            array_values(array_filter($events, static fn(object $event): bool => $event instanceof PublicEventContract)),
        ];
    }
}
