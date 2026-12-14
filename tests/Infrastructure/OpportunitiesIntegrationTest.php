<?php

declare(strict_types=1);

namespace ArchIM\Crm\Infrastructure;

use ArchIM\Contract\Party\PartyContract;
use ArchIM\Crm\Fixtures\Interactions;
use ArchIM\Crm\Fixtures\Opportunities;
use ArchIM\Crm\Infrastructure\Config\CrmConfig;
use ArchIM\Crm\Infrastructure\Party\CrmParties;
use ArchIM\Crm\Infrastructure\ReadModel\OpportunitiesProjection;
use ArchIM\Crm\Opportunity;
use ArchIM\Crm\Opportunity\LossReason;
use ArchIM\Crm\Opportunity\StageName;
use ArchIM\Crm\PublishedLanguage\Command\LinkInteraction;
use ArchIM\Crm\PublishedLanguage\Command\LoseOpportunity;
use ArchIM\Crm\PublishedLanguage\Command\MoveOpportunity;
use ArchIM\Crm\PublishedLanguage\Command\RecordInteraction;
use ArchIM\Crm\PublishedLanguage\Command\RetractInteraction;
use ArchIM\Crm\PublishedLanguage\Command\ReviseOpportunityPlan;
use ArchIM\Crm\PublishedLanguage\Command\WinOpportunity;
use ArchIM\Crm\PublishedLanguage\Exception\OpportunityNotAllowed;
use ArchIM\Crm\PublishedLanguage\InteractionGateway;
use ArchIM\Crm\PublishedLanguage\InteractionId;
use ArchIM\Crm\PublishedLanguage\OpportunityGateway;
use ArchIM\Crm\PublishedLanguage\OpportunityId;
use ArchIM\Crm\PublishedLanguage\PartyId;
use ArchIM\Crm\ReadModel\CrmQueriesGateway;
use ArchIM\Crm\ReadModel\FindPipeline;
use ArchIM\Crm\ReadModel\Forecast;
use ArchIM\Crm\ReadModel\ForecastAccuracy;
use ArchIM\Crm\ReadModel\ForecastLine;
use ArchIM\Crm\ReadModel\OpportunityRecord;
use ArchIM\Messaging\MessageHeaders;
use ArchIM\Messaging\Outbox\OutboxConfig;
use ArchIM\Quantity\Money\Money;
use ArchIM\Testing\JsonSchemaContract;
use Ecotone\Lite\Test\FlowTestSupport;
use Ecotone\Messaging\Conversion\MediaType;
use Ecotone\Modelling\EventBus;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Ramsey\Uuid\Uuid;

/**
 * Opportunities on real PostgreSQL (phase 4c): the pipeline, the forecast weighted by the probability of stages, how
 * accurate the plans were against the outcome, the interactions that carried an opportunity out, and the erasure of
 * its free text with the person (ADR 0011).
 */
#[Group('integration')]
final class OpportunitiesIntegrationTest extends TestCase
{
    private const string PARTY_SCHEMAS = PartyContract::PUBLIC_EVENTS;
    private const string AT = '2026-12-02T10:00:00+00:00';

    private FlowTestSupport $ecotone;

    private OpportunityGateway $opportunities;

    protected function setUp(): void
    {
        CrmDatabase::requireDatabase($this);
        CrmDatabase::clearChannel(OutboxConfig::CHANNEL);
        $this->ecotone = CrmDatabase::bootstrap();
        // the forecast sums every open opportunity: those of earlier runs in the test currency are left out of it
        CrmDatabase::connection()->executeStatement('DELETE FROM ' . OpportunitiesProjection::TABLE . " WHERE status = 'open' AND expected_currency = 'XTS'");
        $this->opportunities = $this->ecotone->getGateway(OpportunityGateway::class);
    }

    #[Test]
    public function the_pipeline_and_the_forecast_weighted_by_the_probability_of_stages(): void
    {
        $client = $this->registered(CrmParties::ORGANIZATION_REGISTERED);
        $this->opportunities->open(Opportunities::open($client, $first = OpportunityId::random(), plan: Opportunities::plan(amount: '1000', closeOn: '2027-03-31', currency: 'XTS')));
        $this->opportunities->open(Opportunities::open($client, $second = OpportunityId::random(), plan: Opportunities::plan(amount: '2000.50', closeOn: '2027-03-15', currency: 'XTS')));
        $this->opportunities->move(new MoveOpportunity($second, StageName::of('negotiation'), new \DateTimeImmutable(self::AT)));
        $this->opportunities->open(Opportunities::open($client, $later = OpportunityId::random(), plan: Opportunities::plan(amount: '500', closeOn: '2027-04-01', currency: 'XTS')));
        $this->opportunities->open(Opportunities::open($client, $won = OpportunityId::random(), plan: Opportunities::plan(amount: '700', closeOn: '2027-03-20', currency: 'XTS')));
        $this->opportunities->win(new WinOpportunity($won, Money::of('650', 'XTS'), new \DateTimeImmutable(self::AT)));

        self::assertSame(
            [[(string) $second, 'negotiation', 70, '2027-03-15'], [(string) $first, 'qualification', 10, '2027-03-31'], [(string) $later, 'qualification', 10, '2027-04-01']],
            array_map(static fn(OpportunityRecord $record): array => [(string) $record->opportunityId, $record->stage, $record->probability, $record->expectedCloseOn], $this->queries()->pipeline(new FindPipeline($client))),
            'open, by the day they are expected to close',
        );
        self::assertEquals(
            [new ForecastLine('XTS', 2, '3000.5', '1500.35')],
            array_values(array_filter($this->queries()->forecast(new Forecast(self::day('2027-03-01'), self::day('2027-03-31'))), static fn(ForecastLine $line): bool => $line->currency === 'XTS')),
            '1000 × 10% + 2000.50 × 70%; the won one and the one closing in April are out',
        );
    }

    #[Test]
    public function the_accuracy_of_the_plans_against_what_happened(): void
    {
        $client = $this->registered(CrmParties::ORGANIZATION_REGISTERED);
        $this->opportunities->open(Opportunities::open($client, $won = OpportunityId::random(), plan: Opportunities::plan(amount: '12000', closeOn: '2027-03-31')));
        $this->opportunities->revisePlan(new ReviseOpportunityPlan($won, Opportunities::plan(amount: '15000', closeOn: '2027-04-30'), new \DateTimeImmutable(self::AT)));
        $this->opportunities->win(new WinOpportunity($won, Money::of('14500', 'PLN'), new \DateTimeImmutable('2027-04-20T09:00:00+00:00')));
        $this->opportunities->open(Opportunities::open($client, $lost = OpportunityId::random(), plan: Opportunities::plan(amount: '3000', closeOn: '2027-04-10')));
        $this->opportunities->lose(new LoseOpportunity($lost, LossReason::of('competitor'), new \DateTimeImmutable('2027-04-21T09:00:00+00:00')));

        $accuracy = array_values(array_filter(
            $this->queries()->forecastAccuracy(new Forecast(self::day('2027-04-20'), self::day('2027-04-21'))),
            static fn(ForecastAccuracy $line): bool => \in_array((string) $line->opportunityId, [(string) $won, (string) $lost], true),
        ));

        self::assertSame([
            [(string) $won, '12000', '2027-03-31', '15000', '2027-04-30', 2, 'won', '14500'],
            [(string) $lost, '3000', '2027-04-10', '3000', '2027-04-10', 1, 'lost', null],
        ], array_map(static fn(ForecastAccuracy $line): array => [(string) $line->opportunityId, $line->firstAmount, $line->firstCloseOn, $line->lastAmount, $line->lastCloseOn, $line->revisions, $line->status, $line->actualAmount], $accuracy));
    }

    /** What it was won for is read in its own currency, which need not be the plan's. */
    #[Test]
    public function an_opportunity_won_is_read_with_the_value_it_was_won_for(): void
    {
        $client = $this->registered(CrmParties::ORGANIZATION_REGISTERED);
        $this->opportunities->open(Opportunities::open($client, $id = OpportunityId::random(), plan: Opportunities::plan(amount: '12000', closeOn: '2027-03-31')));
        $this->opportunities->win(new WinOpportunity($id, Money::of('3100.50', 'EUR'), new \DateTimeImmutable('2027-04-20T09:00:00+00:00')));

        $record = $this->queries()->opportunity($id);

        self::assertSame(['won', '3100.5', 'EUR', 'PLN'], [$record?->status, $record?->actualAmount, $record?->actualCurrency, $record?->expectedCurrency]);
    }

    #[Test]
    public function an_opportunity_is_carried_out_through_interactions_recorded_with_its_party(): void
    {
        $client = $this->registered(CrmParties::ORGANIZATION_REGISTERED);
        $this->opportunities->open(Opportunities::open($client, $id = OpportunityId::random()));
        $interactions = $this->ecotone->getGateway(InteractionGateway::class);
        $interactions->record(new RecordInteraction($call = InteractionId::random(), $client, Interactions::call(), new \DateTimeImmutable(self::AT)));
        $interactions->record(new RecordInteraction($mistake = InteractionId::random(), $client, Interactions::call(), new \DateTimeImmutable(self::AT)));
        $interactions->retract(new RetractInteraction($mistake, new \DateTimeImmutable(self::AT)));

        $this->opportunities->linkInteraction(new LinkInteraction($id, $call, new \DateTimeImmutable(self::AT)));
        try {
            $this->opportunities->linkInteraction(new LinkInteraction($id, $mistake, new \DateTimeImmutable(self::AT)));
            self::fail('A retracted interaction carries nothing out');
        } catch (OpportunityNotAllowed) {
        }

        self::assertSame([(string) $call], $this->queries()->opportunity($id)?->interactions);

        $interactions->record(new RecordInteraction($later = InteractionId::random(), $client, Interactions::call(), new \DateTimeImmutable(self::AT)));
        $this->opportunities->linkInteraction(new LinkInteraction($id, $later, new \DateTimeImmutable(self::AT)));
        $interactions->retract(new RetractInteraction($later, new \DateTimeImmutable(self::AT)));
        self::assertSame([(string) $call], $this->queries()->opportunity($id)?->interactions, 'retracted after it was linked');
    }

    #[Test]
    public function an_erased_person_s_opportunity_keeps_its_forecast_without_its_title_and_next_step(): void
    {
        $person = $this->registered(CrmParties::PERSON_REGISTERED);
        $unique = bin2hex(random_bytes(6));
        $this->opportunities->open(Opportunities::open($person, $id = OpportunityId::random(), title: 'Oferta ' . $unique, plan: Opportunities::plan(step: 'Zadzwonić ' . $unique)));
        self::assertStringNotContainsString($unique, CrmDatabase::storedEventsOf(Opportunity::STREAM, (string) $id), 'sealed in the event store');

        $this->deliver(CrmParties::PERSONAL_DATA_ERASED, $person, 5, ['erasedAt' => '2026-12-20T09:00:00+00:00']);

        $record = $this->queries()->opportunity($id);
        self::assertNotNull($record);
        self::assertSame([null, null, '2027-01-15', '12000', 'qualification'], [$record->title, $record->nextStep, $record->nextStepDueOn, $record->expectedAmount, $record->stage]);
    }

    private function registered(string $publicName): PartyId
    {
        $this->deliver($publicName, $party = PartyId::random(), 1);

        return $party;
    }

    /** @param array<string, mixed> $fields */
    private function deliver(string $publicName, PartyId $party, int $version, array $fields = []): void
    {
        $payload = ['id' => (string) $party, 'version' => $version] + $fields + JsonSchemaContract::examples(self::PARTY_SCHEMAS . $publicName . '.json')[0];
        JsonSchemaContract::assertMatches(self::PARTY_SCHEMAS . $publicName . '.json', $payload);
        $this->ecotone->getGateway(EventBus::class)->publishWithRouting($publicName, json_encode($payload, \JSON_THROW_ON_ERROR), MediaType::APPLICATION_JSON, [
            MessageHeaders::PUBLIC_EVENT_ID => Uuid::uuid4()->toString(),
            MessageHeaders::PUBLIC_EVENT_OCCURRED_AT => time(),
        ]);
        CrmDatabase::drain($this->ecotone, CrmConfig::PARTY_EVENTS);
    }

    private function queries(): CrmQueriesGateway
    {
        return $this->ecotone->getGateway(CrmQueriesGateway::class);
    }

    private static function day(string $day): \DateTimeImmutable
    {
        return new \DateTimeImmutable($day . 'T00:00:00+00:00');
    }
}
