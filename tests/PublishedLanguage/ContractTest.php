<?php

declare(strict_types=1);

namespace ArchIM\Crm\PublishedLanguage;

use ArchIM\Contract\Crm\CrmContract;
use ArchIM\Crm\CrmTestSupport;
use ArchIM\Crm\Fixtures\Consents;
use ArchIM\Crm\Fixtures\InMemoryKnownParties;
use ArchIM\Crm\Fixtures\Interactions;
use ArchIM\Crm\Fixtures\Leads;
use ArchIM\Crm\Fixtures\Opportunities;
use ArchIM\Crm\Fixtures\TeamStandIn;
use ArchIM\Crm\Opportunity\LossReason;
use ArchIM\Crm\Opportunity\StageName;
use ArchIM\Crm\PublishedLanguage\Command\AmendInteraction;
use ArchIM\Crm\PublishedLanguage\Command\ConvertLeadToKnownParty;
use ArchIM\Crm\PublishedLanguage\Command\LoseOpportunity;
use ArchIM\Crm\PublishedLanguage\Command\MoveOpportunity;
use ArchIM\Crm\PublishedLanguage\Command\RecordInteraction;
use ArchIM\Crm\PublishedLanguage\Command\RetractInteraction;
use ArchIM\Crm\PublishedLanguage\Command\ReviseOpportunityPlan;
use ArchIM\Crm\PublishedLanguage\Command\WinOpportunity;
use ArchIM\Messaging\PublicEvent as PublicEventContract;
use ArchIM\Messaging\PublicEventPayload;
use ArchIM\Quantity\Money\Money;
use ArchIM\Testing\JsonSchemaContract;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The JSON contracts of CRM's public events, from both sides: what CRM publishes matches its schemas and carries no
 * subject or notes, every example is accepted, and a consumer in another deployment follows the interactions.
 */
final class ContractTest extends TestCase
{
    public const string PUBLIC_EVENTS = CrmContract::PUBLIC_EVENTS;

    /** @return iterable<string, array{string}> */
    public static function schema_provider(): iterable
    {
        foreach (glob(self::PUBLIC_EVENTS . 'public.*.json') ?: [] as $file) {
            yield basename($file) => [$file];
        }
    }

    #[Test]
    #[DataProvider('schema_provider')]
    public function every_example_of_a_schema_matches_it(string $schemaFile): void
    {
        foreach (JsonSchemaContract::examples($schemaFile) as $example) {
            JsonSchemaContract::assertMatches($schemaFile, $example);
        }
    }

    #[Test]
    public function every_public_event_has_a_schema_named_after_it_and_no_schema_is_left_over(): void
    {
        $names = [];
        foreach (glob(__DIR__ . '/../../src/PublishedLanguage/PublicEvent/*.php') ?: [] as $file) {
            /** @var class-string<PublicEventContract> $class */
            $class = __NAMESPACE__ . '\\PublicEvent\\' . basename($file, '.php');
            $names[] = $class::publicName() . '.json';
        }

        self::assertEqualsCanonicalizing(array_map(basename(...), glob(self::PUBLIC_EVENTS . 'public.*.json') ?: []), $names);
    }

    /** A new public event is re-publishable to a consumer deployed later (ADR 0010) unless it starts work elsewhere. */
    #[Test]
    public function every_public_event_with_a_schema_can_be_re_published(): void
    {
        $schemas = array_map(static fn(string $file): string => basename($file, '.json'), glob(self::PUBLIC_EVENTS . 'public.*.json') ?: []);

        self::assertEqualsCanonicalizing($schemas, RepublishablePublicEvents::PUBLIC_EVENTS);
    }

    #[Test]
    public function the_public_events_crm_publishes_match_their_schemas_carry_no_personal_data_and_a_consumer_follows_them(): void
    {
        $parties = new InMemoryKnownParties();
        $parties->know($client = PartyId::random(), $salesperson = PartyId::random());
        $ecotone = CrmTestSupport::bootstrap($parties);
        $interactions = CrmTestSupport::interactions($ecotone);
        $at = new \DateTimeImmutable('2026-11-30T15:00:00+00:00');
        $call = InteractionId::random();
        $mistake = InteractionId::random();
        $interactions->record(new RecordInteraction($call, $client, Interactions::call($salesperson), $at));
        $interactions->record(new RecordInteraction($mistake, $client, Interactions::call(), $at));
        $interactions->amend(new AmendInteraction($call, Interactions::call($salesperson, kind: 'meeting'), $at));
        $interactions->retract(new RetractInteraction($mistake, $at));
        $team = new TeamStandIn();

        $published = array_filter($ecotone->getRecordedEvents(), static fn(object $event): bool => $event instanceof PublicEventContract);
        foreach (array_reverse($published) as $event) {
            $json = PublicEventPayload::toJson($event);
            self::assertStringNotContainsString('wycenę', $json, 'notes stay in CRM');
            self::assertStringNotContainsString('Oferta', $json, 'the subject stays in CRM');
            $payload = json_decode($json, true, flags: \JSON_THROW_ON_ERROR);
            JsonSchemaContract::assertMatches(self::PUBLIC_EVENTS . $event::publicName() . '.json', $payload);
            $team->receive($event::publicName(), $payload);
        }

        self::assertCount(4, $published);
        self::assertSame([(string) $call => 'meeting'], $team->with((string) $client), 'delivered in reverse, followed by version');
    }

    #[Test]
    public function the_consents_crm_publishes_match_their_schemas_carry_no_detail_of_the_source_and_a_consumer_follows_them(): void
    {
        $parties = new InMemoryKnownParties();
        $parties->know($subscriber = PartyId::random(), $unsubscribed = PartyId::random());
        $ecotone = CrmTestSupport::bootstrap($parties);
        $consents = CrmTestSupport::consents($ecotone);
        $consents->give(Consents::newsletter($subscriber, until: '2027-12-01T10:00:00+00:00'));
        $consents->give(Consents::newsletter($unsubscribed));
        $consents->withdraw(Consents::withdrawNewsletter($unsubscribed));
        $team = new TeamStandIn();

        $published = array_filter($ecotone->getRecordedEvents(), static fn(object $event): bool => $event instanceof PublicEventContract);
        foreach (array_reverse($published) as $event) {
            $json = PublicEventPayload::toJson($event);
            self::assertStringNotContainsString('203.0.113.7', $json, 'the detail of the source stays in CRM');
            $payload = json_decode($json, true, flags: \JSON_THROW_ON_ERROR);
            JsonSchemaContract::assertMatches(self::PUBLIC_EVENTS . $event::publicName() . '.json', $payload);
            $team->receive($event::publicName(), $payload);
        }

        self::assertCount(3, $published);
        self::assertSame([(string) $subscriber], $team->given('newsletter', 'email'), 'delivered in reverse, followed by version');
    }

    #[Test]
    public function the_opportunities_crm_publishes_match_their_schemas_carry_no_title_or_next_step_and_a_consumer_follows_them(): void
    {
        $parties = new InMemoryKnownParties();
        $parties->knowOrganization($client = PartyId::random());
        $ecotone = CrmTestSupport::bootstrap($parties);
        $opportunities = CrmTestSupport::opportunities($ecotone);
        $at = new \DateTimeImmutable('2026-12-02T10:00:00+00:00');
        $opportunities->open(Opportunities::open($client, $won = OpportunityId::random()));
        $opportunities->move(new MoveOpportunity($won, StageName::of('negotiation'), $at));
        $opportunities->revisePlan(new ReviseOpportunityPlan($won, Opportunities::plan(amount: '15000.50'), $at));
        $opportunities->win(new WinOpportunity($won, Money::of('14500.25', 'PLN'), $at));
        $opportunities->open(Opportunities::open($client, $lost = OpportunityId::random()));
        $opportunities->lose(new LoseOpportunity($lost, LossReason::of('no-budget'), $at));
        $team = new TeamStandIn();

        $published = array_filter($ecotone->getRecordedEvents(), static fn(object $event): bool => $event instanceof PublicEventContract);
        foreach (array_reverse($published) as $event) {
            $json = PublicEventPayload::toJson($event);
            self::assertStringNotContainsString('ACME', $json, 'the title stays in CRM');
            self::assertStringNotContainsString('ofertę', $json, 'the next step stays in CRM');
            $payload = json_decode($json, true, flags: \JSON_THROW_ON_ERROR);
            JsonSchemaContract::assertMatches(self::PUBLIC_EVENTS . $event::publicName() . '.json', $payload);
            $team->receive($event::publicName(), $payload);
        }

        self::assertCount(6, $published);
        self::assertSame(['PLN' => '14500.25'], $team->won(), 'delivered in reverse, the outcome kept');
        self::assertSame('lost', $team->opportunities[(string) $lost]['status']);
    }

    #[Test]
    public function a_converted_lead_is_published_matching_its_schema_without_the_prospect_s_data(): void
    {
        $parties = new InMemoryKnownParties();
        $parties->knowOrganization($known = PartyId::random());
        $ecotone = CrmTestSupport::bootstrap($parties);
        $leads = CrmTestSupport::leads($ecotone);
        Leads::qualified($leads, $registered = LeadId::random());
        $leads->convert(Leads::convert($registered));
        Leads::answerRegistration($ecotone, $registered);
        Leads::qualified($leads, $toKnown = LeadId::random());
        $leads->convertToKnownParty(new ConvertLeadToKnownParty($toKnown, $known, Leads::proposed(), new \DateTimeImmutable(Leads::AT)));
        $team = new TeamStandIn();

        $published = array_filter($ecotone->getRecordedEvents(), static fn(object $event): bool => $event instanceof PublicEvent\LeadConverted);
        foreach ($published as $event) {
            $json = PublicEventPayload::toJson($event);
            self::assertStringNotContainsString('Nowak', $json, 'the prospect stays in CRM');
            $payload = json_decode($json, true, flags: \JSON_THROW_ON_ERROR);
            JsonSchemaContract::assertMatches(self::PUBLIC_EVENTS . $event::publicName() . '.json', $payload);
            $team->receive($event::publicName(), $payload);
        }

        self::assertSame([
            (string) $registered => ['party' => (string) $registered->partyItBecomes(), 'opportunity' => (string) $registered->opportunityItOpens()],
            (string) $toKnown => ['party' => (string) $known, 'opportunity' => (string) $toKnown->opportunityItOpens()],
        ], $team->converted);
    }

    #[Test]
    #[DataProvider('schema_provider')]
    public function a_consumer_in_another_deployment_reads_every_example(string $schemaFile): void
    {
        $team = new TeamStandIn();

        foreach (JsonSchemaContract::examples($schemaFile) as $example) {
            $team->receive(basename($schemaFile, '.json'), $example);
        }

        self::assertNotSame([], [...$team->interactions, ...$team->consents, ...$team->opportunities, ...$team->converted]);
    }

    #[Test]
    public function schemas_reject_what_a_consumer_could_not_read(): void
    {
        $recorded = self::PUBLIC_EVENTS . 'public.crm.interaction_recorded.json';
        $example = JsonSchemaContract::examples($recorded)[0];

        JsonSchemaContract::assertRejects($recorded, ['kind' => 'Phone Call'] + $example);
        JsonSchemaContract::assertRejects($recorded, ['participants' => [['party' => $example['about'], 'role' => 'about']]] + $example);
        JsonSchemaContract::assertRejects($recorded, ['about' => 'client-7'] + $example);

        $given = self::PUBLIC_EVENTS . 'public.crm.consent_given.json';
        $example = JsonSchemaContract::examples($given)[0];
        JsonSchemaContract::assertRejects($given, ['legalBasis' => 'because'] + $example);
        JsonSchemaContract::assertRejects($given, ['channel' => 'E-mail'] + $example);
        $withoutValidity = $example;
        unset($withoutValidity['validUntil']);
        JsonSchemaContract::assertRejects($given, $withoutValidity);
    }
}
