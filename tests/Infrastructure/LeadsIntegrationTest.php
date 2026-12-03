<?php

declare(strict_types=1);

namespace ArchIM\Crm\Infrastructure;

use ArchIM\Contract\Party\PartyContract;
use ArchIM\Crm\Fixtures\Interactions;
use ArchIM\Crm\Fixtures\Leads;
use ArchIM\Crm\Fixtures\Opportunities;
use ArchIM\Crm\Fixtures\RecordingDistributedBus;
use ArchIM\Crm\Infrastructure\Config\CrmConfig;
use ArchIM\Crm\Infrastructure\Party\CrmParties;
use ArchIM\Crm\Infrastructure\PersonalData\CrmPersonalDataKeys;
use ArchIM\Crm\Lead;
use ArchIM\Crm\Lead\LeadStatus;
use ArchIM\Crm\Lead\Prospect;
use ArchIM\Crm\Opportunity\StageName;
use ArchIM\Crm\PublishedLanguage\Command\ConvertLeadToKnownParty;
use ArchIM\Crm\PublishedLanguage\Command\EraseLeadPersonalData;
use ArchIM\Crm\PublishedLanguage\Command\MoveOpportunity;
use ArchIM\Crm\PublishedLanguage\Command\RecordInteraction;
use ArchIM\Crm\PublishedLanguage\Command\WinOpportunity;
use ArchIM\Crm\PublishedLanguage\Distributed\CrmReplies;
use ArchIM\Crm\PublishedLanguage\Exception\LeadNotAllowed;
use ArchIM\Crm\PublishedLanguage\InteractionGateway;
use ArchIM\Crm\PublishedLanguage\InteractionId;
use ArchIM\Crm\PublishedLanguage\LeadGateway;
use ArchIM\Crm\PublishedLanguage\LeadId;
use ArchIM\Crm\PublishedLanguage\OpportunityGateway;
use ArchIM\Crm\PublishedLanguage\OpportunityId;
use ArchIM\Crm\PublishedLanguage\PartyId;
use ArchIM\Crm\PublishedLanguage\PublicEvent\LeadConverted;
use ArchIM\Crm\ReadModel\CrmQueriesGateway;
use ArchIM\Crm\ReadModel\FindLeads;
use ArchIM\Crm\ReadModel\LeadRecord;
use ArchIM\Messaging\MessageHeaders;
use ArchIM\Messaging\Outbox\OutboxConfig;
use ArchIM\Messaging\Reply\ReplyTo;
use ArchIM\Quantity\Money\Money;
use ArchIM\Testing\JsonSchemaContract;
use Ecotone\Dbal\Recoverability\DeadLetterGateway;
use Ecotone\Lite\Test\FlowTestSupport;
use Ecotone\Messaging\Conversion\MediaType;
use Ecotone\Messaging\Endpoint\ExecutionPollingMetadata;
use Ecotone\Modelling\CommandBus;
use Ecotone\Modelling\EventBus;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Ramsey\Uuid\Uuid;

/**
 * Leads on real PostgreSQL (phase 4c): converted through Party's commands over the Distributed Bus (ADR 0012), sent
 * from the DBAL channel `crm.party_commands` and answered as another deployment answers, with the prospect's data
 * sealed in the event store and on the channel, and erased with the lead or with the party it became (ADR 0011).
 */
#[Group('integration')]
final class LeadsIntegrationTest extends TestCase
{
    private const string PARTY_COMMANDS = PartyContract::DISTRIBUTED;
    private const string PARTY_EVENTS = PartyContract::PUBLIC_EVENTS;

    private FlowTestSupport $ecotone;

    private RecordingDistributedBus $bus;

    private LeadGateway $leads;

    protected function setUp(): void
    {
        CrmDatabase::requireDatabase($this);
        CrmDatabase::clearChannel(OutboxConfig::CHANNEL);
        CrmDatabase::clearChannel(CrmConfig::PARTY_COMMANDS);
        $this->ecotone = CrmDatabase::bootstrap($this->bus = new RecordingDistributedBus());
        $this->leads = $this->ecotone->getGateway(LeadGateway::class);
    }

    #[Test]
    public function a_lead_is_registered_in_party_with_its_data_sealed_until_it_is_sent_and_opens_its_opportunity_once(): void
    {
        $lead = LeadId::random();
        $lastName = 'Nowak-' . bin2hex(random_bytes(6));
        Leads::qualified($this->leads, $lead, Prospect::person('Ewa', $lastName));
        $this->leads->convert(Leads::convert($lead));

        self::assertStringNotContainsString($lastName, CrmDatabase::storedEventsOf(Lead::STREAM, (string) $lead), 'sealed in the event store');
        $waiting = CrmDatabase::connection()->fetchFirstColumn('SELECT body FROM enqueue WHERE queue = ?', [CrmConfig::PARTY_COMMANDS]);
        self::assertCount(1, $waiting, 'waiting on crm.party_commands until the conversion committed');
        self::assertStringNotContainsString($lastName, $waiting[0], 'sealed on crm.party_commands');
        $sent = $this->sentToParty();
        self::assertSame(['party.register_person', $lastName], [$sent[0]['routingKey'], $sent[0]['command']['lastName']], 'Party gets the name it registers');

        $this->answer(CrmReplies::LEAD_PARTY_REGISTERED, 'leadId', (string) $lead, ['command' => 'party.register_person', 'partyId' => (string) $lead->partyItBecomes(), 'outcome' => 'registered', 'reason' => null]);
        $this->answer(CrmReplies::LEAD_PARTY_REGISTERED, 'leadId', (string) $lead, ['command' => 'party.register_person', 'partyId' => (string) $lead->partyItBecomes(), 'outcome' => 'registered', 'reason' => null]);

        $record = $this->lead($lead);
        self::assertSame([LeadStatus::Converted, 'Ewa', $lastName], [$record->status, $record->firstName, $record->lastName]);
        self::assertTrue($record->party?->equals($lead->partyItBecomes()));
        $opportunity = $this->queries()->opportunity($lead->opportunityItOpens());
        self::assertSame(['Długopisy dla Ewy', 'qualification', (string) $lead->partyItBecomes()], [$opportunity?->title, $opportunity?->stage, (string) $opportunity?->party]);
        self::assertCount(1, array_filter(CrmDatabase::waitingIn(OutboxConfig::CHANNEL), static fn(array $message): bool => $message['name'] === LeadConverted::PUBLIC_NAME && $message['payload']['id'] === (string) $lead), 'published once');
        $this->ecotone->getGateway(InteractionGateway::class)->record(new RecordInteraction(InteractionId::random(), $lead->partyItBecomes(), Interactions::call(), new \DateTimeImmutable(Leads::AT)));

        $this->deliver(CrmParties::PERSON_REGISTERED, $lead->partyItBecomes(), 1);
        self::assertSame('person', CrmDatabase::connection()->fetchOne('SELECT kind FROM ' . CrmParties::TABLE . ' WHERE party_id = ?', [(string) $lead->partyItBecomes()]), 'Party\'s event finds it known');
    }

    #[Test]
    public function when_party_erases_the_party_a_lead_became_the_lead_s_data_goes_with_it(): void
    {
        $lead = LeadId::random();
        $lastName = 'Nowak-' . bin2hex(random_bytes(6));
        Leads::qualified($this->leads, $lead, Prospect::person('Ewa', $lastName));
        $this->leads->convert(Leads::convert($lead));
        $this->sentToParty();
        $this->answer(CrmReplies::LEAD_PARTY_REGISTERED, 'leadId', (string) $lead, ['command' => 'party.register_person', 'partyId' => (string) $lead->partyItBecomes(), 'outcome' => 'registered', 'reason' => null]);

        $this->deliver(CrmParties::PERSONAL_DATA_ERASED, $lead->partyItBecomes(), 3, ['erasedAt' => '2026-12-20T09:00:00+00:00']);

        $record = $this->lead($lead);
        self::assertSame([LeadStatus::Converted, 'person', null, null], [$record->status, $record->kind, $record->firstName, $record->lastName]);
        self::assertNull($this->queries()->opportunity($lead->opportunityItOpens())?->title);
        self::assertFalse(CrmDatabase::connection()->fetchOne('SELECT 1 FROM ' . CrmPersonalDataKeys::TABLE . ' WHERE party_id = ?', [(string) $lead->partyItBecomes()]), 'one key for the lead and the party');
    }

    #[Test]
    public function a_lead_s_own_data_is_erased_before_it_is_converted_or_when_it_is_a_party_crm_knows(): void
    {
        Leads::qualified($this->leads, $erased = LeadId::random());
        $this->leads->erasePersonalData(new EraseLeadPersonalData($erased, new \DateTimeImmutable(Leads::AT)));

        $this->deliver(CrmParties::ORGANIZATION_REGISTERED, $known = PartyId::random(), 1);
        Leads::qualified($this->leads, $toKnown = LeadId::random());
        $this->leads->convertToKnownParty(new ConvertLeadToKnownParty($toKnown, $known, Leads::proposed(), new \DateTimeImmutable(Leads::AT)));

        foreach ([$erased, $toKnown] as $lead) {
            $record = $this->lead($lead);
            self::assertSame([null, null], [$record->firstName, $record->lastName]);
            self::assertFalse(CrmDatabase::connection()->fetchOne('SELECT 1 FROM ' . CrmPersonalDataKeys::TABLE . ' WHERE party_id = ?', [(string) $lead->partyItBecomes()]));
        }
        self::assertSame(LeadStatus::Converted, $this->lead($toKnown)->status);
        self::assertSame('Długopisy dla Ewy', $this->queries()->opportunity($toKnown->opportunityItOpens())?->title, 'sealed with the known party\'s key');
        self::assertSame([], $this->sentToParty(), 'nothing registered in Party');
        $ids = fn(?LeadStatus $status): array => array_map(static fn(LeadRecord $record): string => (string) $record->leadId, $this->queries()->leads(new FindLeads($status)));
        self::assertSame([true, false], [\in_array((string) $erased, $ids(LeadStatus::Qualified), true), \in_array((string) $toKnown, $ids(LeadStatus::Qualified), true)], 'by status');
        self::assertContains((string) $toKnown, $ids(null), 'all of them');
    }

    #[Test]
    public function a_won_opportunity_asks_party_to_make_its_party_a_client_and_keeps_the_answer(): void
    {
        $this->deliver(CrmParties::ORGANIZATION_REGISTERED, $client = PartyId::random(), 1);
        $opportunities = $this->ecotone->getGateway(OpportunityGateway::class);
        $opportunities->open(Opportunities::open($client, $won = OpportunityId::random()));
        $opportunities->win(new WinOpportunity($won, Money::of('100', 'PLN'), new \DateTimeImmutable(Leads::AT)));

        $sent = $this->sentToParty();
        self::assertSame(['party.add_role', (string) $client, 'client'], [$sent[0]['routingKey'], $sent[0]['command']['partyId'], $sent[0]['command']['role']]);
        $this->answer(CrmReplies::OPPORTUNITY_CLIENT_ROLE, 'opportunityId', (string) $won, ['command' => 'party.add_role', 'partyId' => (string) $client, 'outcome' => 'role_added', 'reason' => null]);

        self::assertSame('added', $this->queries()->opportunity($won)?->clientRole);
    }

    /**
     * The party a lead becomes erased before its answer was handled: the opportunity opens with its text erased, and
     * both streams still load (ADR 0011).
     */
    #[Test]
    public function a_lead_whose_party_was_erased_before_party_s_answer_arrived_opens_its_opportunity_without_its_text(): void
    {
        Leads::qualified($this->leads, $lead = LeadId::random());
        $this->leads->convert(Leads::convert($lead));
        $this->sentToParty();
        $this->deliver(CrmParties::PERSONAL_DATA_ERASED, $lead->partyItBecomes(), 2, ['erasedAt' => '2026-12-20T09:00:00+00:00']);

        $this->answer(CrmReplies::LEAD_PARTY_REGISTERED, 'leadId', (string) $lead, ['command' => 'party.register_person', 'partyId' => (string) $lead->partyItBecomes(), 'outcome' => 'registered', 'reason' => null]);
        $this->answer(CrmReplies::LEAD_PARTY_REGISTERED, 'leadId', (string) $lead, ['command' => 'party.register_person', 'partyId' => (string) $lead->partyItBecomes(), 'outcome' => 'registered', 'reason' => null]);
        $this->ecotone->getGateway(OpportunityGateway::class)->move(new MoveOpportunity($lead->opportunityItOpens(), StageName::of('proposal'), new \DateTimeImmutable(Leads::AT)));

        $opportunity = $this->queries()->opportunity($lead->opportunityItOpens());
        self::assertSame([null, null, 'proposal'], [$opportunity?->title, $opportunity?->nextStep, $opportunity?->stage], 'the streams load again');
        self::assertFalse(CrmDatabase::connection()->fetchOne('SELECT 1 FROM ' . CrmPersonalDataKeys::TABLE . ' WHERE party_id = ?', [(string) $lead->partyItBecomes()]), 'no new key made for erased text');
    }

    #[Test]
    public function a_lead_whose_data_reads_as_erased_is_not_converted(): void
    {
        Leads::qualified($this->leads, $lead = LeadId::random());
        CrmDatabase::connection()->executeStatement('DELETE FROM ' . CrmPersonalDataKeys::TABLE . ' WHERE party_id = ?', [(string) $lead->partyItBecomes()]);

        try {
            $this->leads->convert(Leads::convert($lead));
            self::fail('Converted with no data to register');
        } catch (LeadNotAllowed $refused) {
            self::assertStringContainsString('no data left to register', $refused->getMessage());
        }
    }

    /** `crm.party_commands` only hands commands to the broker: a forwarding channel (outbox.md). */
    #[Test]
    public function a_command_to_party_waits_while_the_broker_is_down_and_is_never_dead_lettered(): void
    {
        $ecotone = CrmDatabase::bootstrap($bus = new RecordingDistributedBus(), errorHandling: true);
        $leads = $ecotone->getGateway(LeadGateway::class);
        Leads::qualified($leads, $lead = LeadId::random());
        $leads->convert(Leads::convert($lead));
        $deadLettersBefore = $ecotone->getGateway(DeadLetterGateway::class)->count();
        $bus->brokerDown = true;

        $ecotone->run(CrmConfig::PARTY_COMMANDS, ExecutionPollingMetadata::createWithFinishWhenNoMessages(failAtError: false)->withExecutionAmountLimit(10));

        self::assertSame(1, (int) CrmDatabase::connection()->fetchOne('SELECT count(*) FROM enqueue WHERE queue = ?', [CrmConfig::PARTY_COMMANDS]), 'retried, still waiting');
        self::assertSame($deadLettersBefore, $ecotone->getGateway(DeadLetterGateway::class)->count(), 'never dead-lettered');
        self::assertSame([], $bus->sentCommands);

        $bus->brokerDown = false;
        sleep(1);
        $ecotone->run(CrmConfig::PARTY_COMMANDS, ExecutionPollingMetadata::createWithFinishWhenNoMessages(failAtError: false)->withExecutionAmountLimit(10));

        self::assertSame(['party.register_person'], array_column($bus->sentCommands, 'routingKey'), 'sent once the broker is back');
    }

    /** @return list<array{routingKey: string, command: array<string, mixed>}> sent to Party, each checked against Party's schema */
    private function sentToParty(): array
    {
        CrmDatabase::drain($this->ecotone, CrmConfig::PARTY_COMMANDS);
        $sent = [];
        foreach ($this->bus->sentCommands as $command) {
            self::assertSame(['party', MediaType::APPLICATION_JSON], [$command['service'], $command['mediaType']]);
            $payload = json_decode($command['payload'], true, flags: \JSON_THROW_ON_ERROR);
            JsonSchemaContract::assertMatches(self::PARTY_COMMANDS . $command['routingKey'] . '.json', $payload);
            $sent[] = ['routingKey' => $command['routingKey'], 'command' => $payload];
        }
        $this->bus->sentCommands = [];

        return $sent;
    }

    /**
     * Party's answer as it arrives over the Distributed Bus: JSON, the target in a `reply.target.*` header.
     *
     * @param array<string, mixed> $outcome
     */
    private function answer(string $routingKey, string $target, string $id, array $outcome): void
    {
        JsonSchemaContract::assertMatches(self::PARTY_COMMANDS . 'party.command_outcome.json', $outcome);
        $this->ecotone->getGateway(CommandBus::class)->sendWithRouting($routingKey, json_encode($outcome, \JSON_THROW_ON_ERROR), MediaType::APPLICATION_JSON, [ReplyTo::targetHeader($target) => $id]);
    }

    /** @param array<string, mixed> $fields */
    private function deliver(string $publicName, PartyId $party, int $version, array $fields = []): void
    {
        $payload = ['id' => (string) $party, 'version' => $version] + $fields + JsonSchemaContract::examples(self::PARTY_EVENTS . $publicName . '.json')[0];
        JsonSchemaContract::assertMatches(self::PARTY_EVENTS . $publicName . '.json', $payload);
        $this->ecotone->getGateway(EventBus::class)->publishWithRouting($publicName, json_encode($payload, \JSON_THROW_ON_ERROR), MediaType::APPLICATION_JSON, [
            MessageHeaders::PUBLIC_EVENT_ID => Uuid::uuid4()->toString(),
            MessageHeaders::PUBLIC_EVENT_OCCURRED_AT => time(),
        ]);
        CrmDatabase::drain($this->ecotone, CrmConfig::PARTY_EVENTS);
    }

    private function lead(LeadId $lead): LeadRecord
    {
        return $this->queries()->lead($lead) ?? self::fail('No lead ' . $lead);
    }

    private function queries(): CrmQueriesGateway
    {
        return $this->ecotone->getGateway(CrmQueriesGateway::class);
    }
}
