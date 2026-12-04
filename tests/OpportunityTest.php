<?php

declare(strict_types=1);

namespace ArchIM\Crm;

use ArchIM\Crm\Fixtures\InMemoryKnownInteractions;
use ArchIM\Crm\Fixtures\InMemoryKnownParties;
use ArchIM\Crm\Fixtures\Leads;
use ArchIM\Crm\Fixtures\Opportunities;
use ArchIM\Crm\Fixtures\RecordingDistributedBus;
use ArchIM\Crm\Opportunity\ConfiguredPipeline;
use ArchIM\Crm\Opportunity\LossReason;
use ArchIM\Crm\Opportunity\NextStep;
use ArchIM\Crm\Opportunity\OpportunityPlan;
use ArchIM\Crm\Opportunity\OpportunityTitle;
use ArchIM\Crm\Opportunity\PipelineStage;
use ArchIM\Crm\Opportunity\StageName;
use ArchIM\Crm\PublishedLanguage\Command\LinkInteraction;
use ArchIM\Crm\PublishedLanguage\Command\LoseOpportunity;
use ArchIM\Crm\PublishedLanguage\Command\MoveOpportunity;
use ArchIM\Crm\PublishedLanguage\Command\ReviseOpportunityPlan;
use ArchIM\Crm\PublishedLanguage\Command\WinOpportunity;
use ArchIM\Crm\PublishedLanguage\Exception\OpportunityNotAllowed;
use ArchIM\Crm\PublishedLanguage\InteractionId;
use ArchIM\Crm\PublishedLanguage\OpportunityId;
use ArchIM\Crm\PublishedLanguage\PartyId;
use ArchIM\Crm\PublishedLanguage\PublicEvent;
use ArchIM\Messaging\PublicEvent as PublicEventContract;
use ArchIM\Quantity\Money\Money;
use Ecotone\Lite\Test\FlowTestSupport;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class OpportunityTest extends TestCase
{
    private const string AT = '2026-12-02T10:00:00+00:00';

    private InMemoryKnownParties $parties;

    private InMemoryKnownInteractions $interactions;

    private PartyId $client;

    protected function setUp(): void
    {
        $this->parties = new InMemoryKnownParties();
        $this->parties->knowOrganization($this->client = PartyId::random());
        $this->interactions = new InMemoryKnownInteractions();
    }

    #[Test]
    public function an_opportunity_goes_through_the_stages_with_its_plans_and_is_won_published_without_its_title_and_next_step(): void
    {
        $ecotone = CrmTestSupport::bootstrap($this->parties);
        $opportunities = CrmTestSupport::opportunities($ecotone);
        $id = OpportunityId::random();

        $opportunities->open(Opportunities::open($this->client, $id));
        $opportunities->move(new MoveOpportunity($id, StageName::of('proposal'), new \DateTimeImmutable(self::AT)));
        $opportunities->revisePlan(new ReviseOpportunityPlan($id, Opportunities::plan(amount: '15000', closeOn: '2027-04-30'), new \DateTimeImmutable(self::AT)));
        $opportunities->win(new WinOpportunity($id, Money::of('14500', 'PLN'), new \DateTimeImmutable(self::AT)));

        self::assertEquals([
            new PublicEvent\OpportunityOpened((string) $id, 1, (string) $this->client, 'qualification', 10, ['amount' => '12000', 'currencyCode' => 'PLN'], '2027-03-31'),
            new PublicEvent\OpportunityMoved((string) $id, 2, (string) $this->client, 'proposal', 40),
            new PublicEvent\OpportunityPlanRevised((string) $id, 3, (string) $this->client, ['amount' => '15000', 'currencyCode' => 'PLN'], '2027-04-30'),
            new PublicEvent\OpportunityWon((string) $id, 4, (string) $this->client, ['amount' => '14500', 'currencyCode' => 'PLN'], new \DateTimeImmutable(self::AT)),
        ], self::published($ecotone));
    }

    #[Test]
    public function the_same_stage_plan_or_outcome_again_changes_nothing_and_a_closed_opportunity_does_not_change(): void
    {
        $ecotone = CrmTestSupport::bootstrap($this->parties);
        $opportunities = CrmTestSupport::opportunities($ecotone);
        $id = OpportunityId::random();
        $opportunities->open(Opportunities::open($this->client, $id));
        $ecotone->getRecordedEvents();

        $opportunities->move(new MoveOpportunity($id, StageName::of('qualification'), new \DateTimeImmutable(self::AT)));
        $opportunities->revisePlan(new ReviseOpportunityPlan($id, Opportunities::plan(), new \DateTimeImmutable(self::AT)));
        $opportunities->lose(new LoseOpportunity($id, LossReason::of('competitor'), new \DateTimeImmutable(self::AT)));
        $opportunities->lose(new LoseOpportunity($id, LossReason::of('competitor'), new \DateTimeImmutable(self::AT)));

        self::assertCount(1, self::published($ecotone), 'lost once; nothing else changed');
        foreach ([
            'moved' => fn() => $opportunities->move(new MoveOpportunity($id, StageName::of('proposal'), new \DateTimeImmutable(self::AT))),
            'revised' => fn() => $opportunities->revisePlan(new ReviseOpportunityPlan($id, Opportunities::plan(amount: '1'), new \DateTimeImmutable(self::AT))),
            'won' => fn() => $opportunities->win(new WinOpportunity($id, Money::of('1', 'PLN'), new \DateTimeImmutable(self::AT))),
            'lost for another reason' => fn() => $opportunities->lose(new LoseOpportunity($id, LossReason::of('price'), new \DateTimeImmutable(self::AT))),
        ] as $case => $change) {
            $this->assertRefused($change, 'is closed', $case);
        }
    }

    #[Test]
    public function an_opportunity_is_won_once_for_a_value_that_is_not_negative(): void
    {
        $ecotone = CrmTestSupport::bootstrap($this->parties);
        $opportunities = CrmTestSupport::opportunities($ecotone);
        $id = OpportunityId::random();
        $opportunities->open(Opportunities::open($this->client, $id));
        $ecotone->getRecordedEvents();

        $this->assertRefused(fn() => $opportunities->win(new WinOpportunity($id, Money::of('-1', 'PLN'), new \DateTimeImmutable(self::AT))), 'negative value', 'negative');
        $opportunities->win(new WinOpportunity($id, Money::of('14500', 'PLN'), new \DateTimeImmutable(self::AT)));
        $opportunities->win(new WinOpportunity($id, Money::of('14500.00', 'PLN'), new \DateTimeImmutable(self::AT)));

        self::assertCount(1, self::published($ecotone), 'won once');
        foreach ([
            'won for another value' => fn() => $opportunities->win(new WinOpportunity($id, Money::of('14000', 'PLN'), new \DateTimeImmutable(self::AT))),
            'won in another currency' => fn() => $opportunities->win(new WinOpportunity($id, Money::of('14500', 'EUR'), new \DateTimeImmutable(self::AT))),
            'lost' => fn() => $opportunities->lose(new LoseOpportunity($id, LossReason::of('price'), new \DateTimeImmutable(self::AT))),
        ] as $case => $change) {
            $this->assertRefused($change, 'is closed', $case);
        }
    }

    #[Test]
    public function an_opportunity_is_with_a_known_party_in_a_stage_of_the_pipeline(): void
    {
        $opportunities = CrmTestSupport::opportunities(CrmTestSupport::bootstrap($this->parties));
        $id = OpportunityId::random();

        $this->assertRefused(fn() => $opportunities->open(Opportunities::open(PartyId::random())), 'is not known to CRM', 'unknown party');
        $this->assertRefused(fn() => $opportunities->open(Opportunities::open($this->client, stage: 'won')), 'is not in the pipeline', 'not a stage');
        $opportunities->open(Opportunities::open($this->client, $id));
        $this->assertRefused(fn() => $opportunities->move(new MoveOpportunity($id, StageName::of('closing'), new \DateTimeImmutable(self::AT))), 'is not in the pipeline', 'moved out of the pipeline');
    }

    #[Test]
    public function an_opportunity_is_carried_out_through_interactions_with_its_party_each_linked_once(): void
    {
        $ecotone = CrmTestSupport::bootstrap($this->parties, $this->interactions);
        $opportunities = CrmTestSupport::opportunities($ecotone);
        $id = OpportunityId::random();
        $opportunities->open(Opportunities::open($this->client, $id));
        $this->interactions->know($call = InteractionId::random(), $this->client);
        $this->interactions->know($other = InteractionId::random(), PartyId::random());
        $ecotone->getRecordedEvents();

        $opportunities->linkInteraction(new LinkInteraction($id, $call, new \DateTimeImmutable(self::AT)));
        $opportunities->linkInteraction(new LinkInteraction($id, $call, new \DateTimeImmutable(self::AT)));

        self::assertCount(1, array_filter($ecotone->getRecordedEvents(), static fn(object $event): bool => $event instanceof Event\InteractionLinked));
        $this->assertRefused(fn() => $opportunities->linkInteraction(new LinkInteraction($id, $other, new \DateTimeImmutable(self::AT))), 'is not an interaction with party', 'another party\'s interaction');

        $opportunities->lose(new LoseOpportunity($id, LossReason::of('competitor'), new \DateTimeImmutable(self::AT)));
        $this->interactions->know($summary = InteractionId::random(), $this->client);
        $opportunities->linkInteraction(new LinkInteraction($id, $call, new \DateTimeImmutable(self::AT)));
        $this->assertRefused(fn() => $opportunities->linkInteraction(new LinkInteraction($id, $summary, new \DateTimeImmutable(self::AT))), 'is closed', 'linked once closed: the execution ends with the outcome');
    }

    #[Test]
    public function plans_pipelines_and_their_days_are_well_formed(): void
    {
        foreach ([
            'a negative expected value' => static fn() => Opportunities::plan(amount: '-1'),
            'a close day with a time' => static fn() => new OpportunityPlan(Money::of('1', 'PLN'), new \DateTimeImmutable('2027-03-31T10:00:00+00:00')),
            'a next step without a description' => static fn() => new NextStep(' ', new \DateTimeImmutable('2027-01-15T00:00:00+00:00')),
            'an erased step with a description' => static fn() => new NextStep('x', new \DateTimeImmutable('2027-01-15T00:00:00+00:00'), erased: true),
            'no title' => static fn() => new OpportunityTitle(''),
            'a probability over 100' => static fn() => new PipelineStage(StageName::of('proposal'), 101),
            'a stage twice' => static fn() => new ConfiguredPipeline([new PipelineStage(StageName::of('proposal'), 40), new PipelineStage(StageName::of('proposal'), 50)]),
            'opened not in UTC' => fn() => Opportunities::open($this->client) && new MoveOpportunity(OpportunityId::random(), StageName::of('proposal'), new \DateTimeImmutable('2026-12-02T11:00:00+01:00')),
        ] as $case => $make) {
            try {
                $make();
                self::fail('Accepted: ' . $case);
            } catch (\InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    #[Test]
    public function an_unknown_answer_to_adding_the_client_role_is_an_error(): void
    {
        $ecotone = CrmTestSupport::bootstrap($this->parties, distributedBus: new RecordingDistributedBus());
        $opportunities = CrmTestSupport::opportunities($ecotone);
        $opportunities->open(Opportunities::open($this->client, $won = OpportunityId::random()));
        $opportunities->win(new WinOpportunity($won, Money::of('100', 'PLN'), new \DateTimeImmutable(self::AT)));

        $this->expectException(\UnexpectedValueException::class);
        $this->expectExceptionMessage('Not an answer to adding a role: postponed');
        Leads::answerClientRole($ecotone, $won, 'postponed');
    }

    private function assertRefused(callable $change, string $because, string $case): void
    {
        try {
            $change();
            self::fail('Allowed: ' . $case);
        } catch (OpportunityNotAllowed $exception) {
            self::assertStringContainsString($because, $exception->getMessage(), $case);
        }
    }

    /** @return list<PublicEventContract> read once */
    private static function published(FlowTestSupport $ecotone): array
    {
        return array_values(array_filter($ecotone->getRecordedEvents(), static fn(object $event): bool => $event instanceof PublicEventContract));
    }
}
