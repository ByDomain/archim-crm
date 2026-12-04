<?php

declare(strict_types=1);

namespace ArchIM\Crm;

use ArchIM\Crm\Fixtures\InMemoryKnownParties;
use ArchIM\Crm\Fixtures\Leads;
use ArchIM\Crm\Fixtures\Opportunities;
use ArchIM\Crm\Fixtures\RecordingDistributedBus;
use ArchIM\Crm\Infrastructure\Config\CrmConfig;
use ArchIM\Crm\Lead\DisqualificationReason;
use ArchIM\Crm\Lead\Prospect;
use ArchIM\Crm\PublishedLanguage\Command\ConvertLeadToKnownParty;
use ArchIM\Crm\PublishedLanguage\Command\DisqualifyLead;
use ArchIM\Crm\PublishedLanguage\Command\EraseLeadPersonalData;
use ArchIM\Crm\PublishedLanguage\Command\QualifyLead;
use ArchIM\Crm\PublishedLanguage\Command\WinOpportunity;
use ArchIM\Crm\PublishedLanguage\Exception\LeadNotAllowed;
use ArchIM\Crm\PublishedLanguage\LeadGateway;
use ArchIM\Crm\PublishedLanguage\LeadId;
use ArchIM\Crm\PublishedLanguage\OpportunityId;
use ArchIM\Crm\PublishedLanguage\PartyId;
use ArchIM\Crm\PublishedLanguage\PublicEvent;
use ArchIM\Messaging\PublicEvent as PublicEventContract;
use ArchIM\PersonalData\InMemoryPersonalDataKeys;
use ArchIM\Quantity\Money\Money;
use Ecotone\Lite\Test\FlowTestSupport;
use Ecotone\Messaging\Endpoint\ExecutionPollingMetadata;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Leads (phase 4c): captured, qualified or disqualified, converted into a party through Party's commands over the
 * Distributed Bus (ADR 0012) or into a party CRM knows, opening their opportunity once however often Party answers.
 */
final class LeadTest extends TestCase
{
    private InMemoryKnownParties $parties;

    private RecordingDistributedBus $bus;

    private InMemoryPersonalDataKeys $keys;

    private FlowTestSupport $ecotone;

    private LeadGateway $leads;

    protected function setUp(): void
    {
        $this->parties = new InMemoryKnownParties();
        $this->ecotone = CrmTestSupport::bootstrap($this->parties, distributedBus: $this->bus = new RecordingDistributedBus(), keys: $this->keys = new InMemoryPersonalDataKeys());
        $this->leads = CrmTestSupport::leads($this->ecotone);
    }

    #[Test]
    public function a_qualified_lead_is_registered_in_party_and_opens_its_opportunity_once_however_often_party_answers(): void
    {
        $lead = LeadId::random();
        Leads::qualified($this->leads, $lead);
        $this->ecotone->getRecordedEvents();

        $this->leads->convert(Leads::convert($lead));

        self::assertSame([[
            'service' => 'party',
            'routingKey' => 'party.register_person',
            'command' => [
                'partyId' => (string) $lead->partyItBecomes(),
                'firstName' => 'Ewa',
                'lastName' => 'Nowak',
                'registeredAt' => '2026-12-02T10:00:00.000000+00:00',
                'replyTo' => ['routingKey' => 'crm.lead.party_registered', 'target' => ['leadId' => (string) $lead], 'service' => 'crm'],
            ],
        ]], $this->sentToParty(), 'sent from crm.party_commands, after the conversion committed');
        self::assertNull($this->opened($lead), 'not before Party answers');

        Leads::answerRegistration($this->ecotone, $lead, 'registered');
        Leads::answerRegistration($this->ecotone, $lead, 'registered');
        Leads::answerRegistration($this->ecotone, $lead, 'refused', 'Party is already registered with other data');

        $events = $this->ecotone->getRecordedEvents();
        self::assertCount(1, array_filter($events, static fn(object $event): bool => $event instanceof Event\LeadConverted), 'converted once');
        self::assertCount(1, array_filter($events, static fn(object $event): bool => $event instanceof Event\OpportunityOpened), 'its opportunity opened once');
        self::assertEquals(
            [new PublicEvent\LeadConverted((string) $lead, 4, (string) $lead->partyItBecomes(), true, (string) $lead->opportunityItOpens(), new \DateTimeImmutable(Leads::AT))],
            array_values(array_filter($events, static fn(object $event): bool => $event instanceof PublicEvent\LeadConverted)),
        );
        self::assertTrue($this->parties->isPerson($lead->partyItBecomes()), 'known from Party\'s answer, before its public event');
        self::assertSame([], $this->sentToParty(), 'nothing sent again');
    }

    #[Test]
    public function an_organization_is_registered_as_an_organization(): void
    {
        $lead = LeadId::random();
        Leads::qualified($this->leads, $lead, Prospect::organization('ACME sp. z o.o.'));

        $this->leads->convert(Leads::convert($lead));
        Leads::answerRegistration($this->ecotone, $lead, 'registered');

        $sent = $this->sentToParty();
        self::assertSame(['party.register_organization', 'ACME sp. z o.o.'], [$sent[0]['routingKey'], $sent[0]['command']['name']]);
        self::assertTrue($this->parties->isKnown($lead->partyItBecomes()));
        self::assertFalse($this->parties->isPerson($lead->partyItBecomes()));
    }

    #[Test]
    public function a_registration_party_refuses_leaves_the_lead_qualified_to_be_converted_again(): void
    {
        $lead = LeadId::random();
        Leads::qualified($this->leads, $lead);
        $this->leads->convert(Leads::convert($lead));
        $this->assertRefused(fn() => $this->leads->convert(Leads::convert($lead)), 'is converting', 'converted while Party has not answered');

        Leads::answerRegistration($this->ecotone, $lead, 'refused', 'Unknown role name: king');
        Leads::answerRegistration($this->ecotone, $lead, 'refused', 'Unknown role name: king');
        $this->ecotone->getRecordedEvents();
        $this->leads->convert(Leads::convert($lead));
        Leads::answerRegistration($this->ecotone, $lead, 'registered');

        self::assertCount(2, $this->sentToParty(), 'asked again');
        self::assertNotNull($this->opened($lead));
    }

    #[Test]
    public function a_lead_that_is_a_party_crm_knows_is_converted_at_once_and_its_own_data_erased(): void
    {
        $this->parties->knowOrganization($known = PartyId::random());
        $lead = LeadId::random();
        Leads::qualified($this->leads, $lead);
        $this->keys->keyFor($lead->partyItBecomes());
        $this->assertRefused(fn() => $this->leads->convertToKnownParty(new ConvertLeadToKnownParty($lead, PartyId::random(), Leads::proposed(), new \DateTimeImmutable(Leads::AT))), 'is not known to CRM', 'an unknown party');

        $this->leads->convertToKnownParty(new ConvertLeadToKnownParty($lead, $known, Leads::proposed(), new \DateTimeImmutable(Leads::AT)));

        $opened = $this->opened($lead);
        self::assertNotNull($opened);
        self::assertTrue($opened->party->equals($known));
        self::assertSame([], $this->sentToParty(), 'nothing registered in Party');
        self::assertNull($this->keys->keyOf($lead->partyItBecomes()), 'the prospect\'s own data is erased: Party holds the party\'s');
    }

    #[Test]
    public function a_lead_is_qualified_or_disqualified_before_it_is_converted(): void
    {
        $lead = LeadId::random();
        $this->leads->capture(Leads::capture($lead));
        $this->assertRefused(fn() => $this->leads->convert(Leads::convert($lead)), 'only a qualified lead is converted', 'captured only');
        $this->leads->qualify(new QualifyLead($lead, new \DateTimeImmutable(Leads::AT)));
        $this->leads->qualify(new QualifyLead($lead, new \DateTimeImmutable(Leads::AT)));
        $this->assertRefused(fn() => $this->leads->convert(Leads::convert($lead, stage: 'won')), 'is not in the pipeline', 'a stage outside the pipeline');
        $this->leads->disqualify(new DisqualifyLead($lead, DisqualificationReason::of('no-budget'), new \DateTimeImmutable(Leads::AT)));
        $this->leads->disqualify(new DisqualifyLead($lead, DisqualificationReason::of('no-budget'), new \DateTimeImmutable(Leads::AT)));

        self::assertSame(
            [Event\LeadCaptured::class, Event\LeadQualified::class, Event\LeadDisqualified::class],
            array_map(get_class(...), array_values(array_filter($this->ecotone->getRecordedEvents(), static fn(object $event): bool => !$event instanceof PublicEventContract))),
            'qualified and disqualified once',
        );
        $this->assertRefused(fn() => $this->leads->disqualify(new DisqualifyLead($lead, DisqualificationReason::of('duplicate'), new \DateTimeImmutable(Leads::AT))), 'disqualified for another reason', 'another reason');
        $this->assertRefused(fn() => $this->leads->qualify(new QualifyLead($lead, new \DateTimeImmutable(Leads::AT))), 'is disqualified', 'qualified once disqualified');
        $this->assertRefused(fn() => $this->leads->convert(Leads::convert($lead)), 'only a qualified lead is converted', 'disqualified');
    }

    #[Test]
    public function a_lead_is_captured_with_its_prospect_s_data(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('captured with its prospect\'s data');

        Leads::capture(LeadId::random(), Prospect::erased('person'));
    }

    #[Test]
    public function a_lead_s_own_data_is_erased_before_it_is_converted_and_with_its_party_after(): void
    {
        $lead = LeadId::random();
        Leads::qualified($this->leads, $lead);
        $this->keys->keyFor($lead->partyItBecomes());
        $this->ecotone->getRecordedEvents();

        $this->leads->erasePersonalData(new EraseLeadPersonalData($lead, new \DateTimeImmutable(Leads::AT)));
        $this->leads->erasePersonalData(new EraseLeadPersonalData($lead, new \DateTimeImmutable(Leads::AT)));

        self::assertCount(1, $this->ecotone->getRecordedEvents(), 'erased once');
        self::assertNull($this->keys->keyOf($lead->partyItBecomes()), 'its key forgotten');
        $this->assertRefused(fn() => $this->leads->convert(Leads::convert($lead)), 'no data left to register', 'converted once erased');

        $converting = LeadId::random();
        Leads::qualified($this->leads, $converting);
        $this->leads->convert(Leads::convert($converting));
        $this->assertRefused(fn() => $this->leads->erasePersonalData(new EraseLeadPersonalData($converting, new \DateTimeImmutable(Leads::AT))), 'is erased in Party', 'while Party registers it');
    }

    #[Test]
    public function a_won_opportunity_makes_its_party_a_client_in_party_and_keeps_the_answer(): void
    {
        $this->parties->knowOrganization($client = PartyId::random());
        $opportunities = CrmTestSupport::opportunities($this->ecotone);
        $opportunities->open(Opportunities::open($client, $won = OpportunityId::random()));
        $opportunities->open(Opportunities::open($client, $refused = OpportunityId::random()));
        $opportunities->win(new WinOpportunity($won, Money::of('14500', 'PLN'), new \DateTimeImmutable(Leads::AT)));
        $opportunities->win(new WinOpportunity($refused, Money::of('100', 'PLN'), new \DateTimeImmutable(Leads::AT)));

        self::assertSame([
            ['partyId' => (string) $client, 'role' => 'client', 'addedAt' => '2026-12-02T10:00:00.000000+00:00', 'replyTo' => ['routingKey' => 'crm.opportunity.client_role', 'target' => ['opportunityId' => (string) $won], 'service' => 'crm']],
            ['partyId' => (string) $client, 'role' => 'client', 'addedAt' => '2026-12-02T10:00:00.000000+00:00', 'replyTo' => ['routingKey' => 'crm.opportunity.client_role', 'target' => ['opportunityId' => (string) $refused], 'service' => 'crm']],
        ], array_column(array_filter($this->sentToParty(), static fn(array $sent): bool => $sent['routingKey'] === 'party.add_role'), 'command'));
        $this->ecotone->getRecordedEvents();

        Leads::answerClientRole($this->ecotone, $won, 'role_added');
        Leads::answerClientRole($this->ecotone, $won, 'role_added');
        Leads::answerClientRole($this->ecotone, $won, 'refused', 'Party is not registered');
        Leads::answerClientRole($this->ecotone, $refused, 'refused', 'Party is not registered');
        Leads::answerClientRole($this->ecotone, $refused, 'refused', 'Party is not registered');

        self::assertEquals([
            new Event\OpportunityClientRoleAdded($won, $client),
            new Event\OpportunityClientRoleRefused($refused, $client, 'Party is not registered'),
        ], $this->ecotone->getRecordedEvents(), 'each answer kept once; a refusal after the role was added changes nothing');
    }

    #[Test]
    public function a_captured_lead_is_disqualified_at_once_and_a_converted_one_never(): void
    {
        $captured = LeadId::random();
        $this->leads->capture(Leads::capture($captured));
        $this->ecotone->getRecordedEvents();

        $this->leads->disqualify(new DisqualifyLead($captured, DisqualificationReason::of('no-budget'), new \DateTimeImmutable(Leads::AT)));

        self::assertEquals([new Event\LeadDisqualified($captured, DisqualificationReason::of('no-budget'), new \DateTimeImmutable(Leads::AT))], array_values(array_filter($this->ecotone->getRecordedEvents(), static fn(object $event): bool => !$event instanceof PublicEventContract)));
        $this->assertRefused(fn() => $this->leads->convertToKnownParty(new ConvertLeadToKnownParty($captured, PartyId::random(), Leads::proposed(), new \DateTimeImmutable(Leads::AT))), 'only a qualified lead is converted', 'a disqualified lead to a known party');

        $converting = LeadId::random();
        Leads::qualified($this->leads, $converting);
        $this->leads->convert(Leads::convert($converting));
        $this->assertRefused(fn() => $this->leads->disqualify(new DisqualifyLead($converting, DisqualificationReason::of('no-budget'), new \DateTimeImmutable(Leads::AT))), 'is converting: it is not disqualified', 'disqualified while converting');
    }

    #[Test]
    public function a_refusal_by_party_is_kept_with_its_reason_and_an_unknown_answer_is_an_error(): void
    {
        $lead = LeadId::random();
        Leads::qualified($this->leads, $lead);
        $this->leads->convert(Leads::convert($lead));
        $this->ecotone->getRecordedEvents();

        Leads::answerRegistration($this->ecotone, $lead, 'refused', 'Unknown role name: king');
        self::assertEquals([new Event\LeadConversionRefused($lead, 'Unknown role name: king')], array_values(array_filter($this->ecotone->getRecordedEvents(), static fn(object $event): bool => !$event instanceof PublicEventContract)));

        $this->leads->convert(Leads::convert($lead));
        $this->expectException(\UnexpectedValueException::class);
        $this->expectExceptionMessage('Not an answer to a registration: postponed');
        Leads::answerRegistration($this->ecotone, $lead, 'postponed');
    }

    #[Test]
    public function a_lead_converted_into_a_party_crm_knows_has_no_data_of_its_own_left_to_erase(): void
    {
        $this->parties->knowOrganization($known = PartyId::random());
        $toKnown = LeadId::random();
        Leads::qualified($this->leads, $toKnown);
        $this->leads->convertToKnownParty(new ConvertLeadToKnownParty($toKnown, $known, Leads::proposed(), new \DateTimeImmutable(Leads::AT)));
        $registered = LeadId::random();
        Leads::qualified($this->leads, $registered);
        $this->leads->convert(Leads::convert($registered));
        Leads::answerRegistration($this->ecotone, $registered, 'registered');
        $this->ecotone->getRecordedEvents();

        $this->leads->erasePersonalData(new EraseLeadPersonalData($toKnown, new \DateTimeImmutable(Leads::AT)));

        self::assertSame([], $this->ecotone->getRecordedEvents(), 'erased when it was converted');
        $this->assertRefused(fn() => $this->leads->erasePersonalData(new EraseLeadPersonalData($registered, new \DateTimeImmutable(Leads::AT))), 'is erased in Party', 'a lead registered in Party');
    }

    /** @return list<array{service: string, routingKey: string, command: array<string, mixed>}> sent since last asked */
    private function sentToParty(): array
    {
        $this->ecotone->run(CrmConfig::PARTY_COMMANDS, ExecutionPollingMetadata::createWithFinishWhenNoMessages()->withStopOnError(true));
        $sent = array_map(static function (array $sent): array {
            self::assertSame('application/json', $sent['mediaType']);

            return ['service' => $sent['service'], 'routingKey' => $sent['routingKey'], 'command' => json_decode($sent['payload'], true, flags: \JSON_THROW_ON_ERROR)];
        }, $this->bus->sentCommands);
        $this->bus->sentCommands = [];

        return $sent;
    }

    private function opened(LeadId $lead): ?Event\OpportunityOpened
    {
        foreach ($this->ecotone->getRecordedEvents() as $event) {
            if ($event instanceof Event\OpportunityOpened && $event->opportunityId->equals($lead->opportunityItOpens())) {
                return $event;
            }
        }

        return null;
    }

    private function assertRefused(callable $change, string $because, string $case): void
    {
        try {
            $change();
            self::fail('Allowed: ' . $case);
        } catch (LeadNotAllowed $exception) {
            self::assertStringContainsString($because, $exception->getMessage(), $case);
        }
    }
}
