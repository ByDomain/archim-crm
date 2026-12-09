<?php

declare(strict_types=1);

namespace ArchIM\Crm\Infrastructure\Distributed;

use ArchIM\Contract\Party\PartyContract;
use ArchIM\Crm\CrmTestSupport;
use ArchIM\Crm\Event\LeadConversionRefused;
use ArchIM\Crm\Event\LeadConverted;
use ArchIM\Crm\Fixtures\InMemoryKnownParties;
use ArchIM\Crm\Fixtures\Leads;
use ArchIM\Crm\Fixtures\Opportunities;
use ArchIM\Crm\Fixtures\RecordingDistributedBus;
use ArchIM\Crm\Infrastructure\Config\CrmConfig;
use ArchIM\Crm\Lead\Prospect;
use ArchIM\Crm\PublishedLanguage\Command\WinOpportunity;
use ArchIM\Crm\PublishedLanguage\LeadId;
use ArchIM\Crm\PublishedLanguage\OpportunityId;
use ArchIM\Crm\PublishedLanguage\PartyId;
use ArchIM\Messaging\ModuleAddresses;
use ArchIM\Quantity\Money\Money;
use ArchIM\Testing\JsonSchemaContract;
use Ecotone\Messaging\Endpoint\ExecutionPollingMetadata;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The sender's side of the commands Party accepts over the Distributed Bus (ADR 0012): what CRM sends matches Party's
 * schemas, and CRM reads every answer Party's schema allows. Only the JSON files are shared, never Party's classes.
 */
final class PartyCommandsContractTest extends TestCase
{
    private const string PARTY_SCHEMAS = PartyContract::DISTRIBUTED;

    #[Test]
    public function the_commands_crm_sends_match_party_s_schemas(): void
    {
        $parties = new InMemoryKnownParties();
        $parties->knowOrganization($client = PartyId::random());
        $ecotone = CrmTestSupport::bootstrap($parties, distributedBus: $bus = new RecordingDistributedBus());
        $leads = CrmTestSupport::leads($ecotone);
        Leads::qualified($leads, $person = LeadId::random());
        Leads::qualified($leads, $organization = LeadId::random(), Prospect::organization('ACME sp. z o.o.'));
        $leads->convert(Leads::convert($person));
        $leads->convert(Leads::convert($organization));
        $opportunities = CrmTestSupport::opportunities($ecotone);
        $opportunities->open(Opportunities::open($client, $won = OpportunityId::random()));
        $opportunities->win(new WinOpportunity($won, Money::of('100', 'PLN'), new \DateTimeImmutable(Leads::AT)));

        $ecotone->run(CrmConfig::PARTY_COMMANDS, ExecutionPollingMetadata::createWithFinishWhenNoMessages()->withStopOnError(true));

        self::assertSame(['party.register_person', 'party.register_organization', 'party.add_role'], array_column($bus->sentCommands, 'routingKey'));
        foreach ($bus->sentCommands as $sent) {
            self::assertSame(PartyCommandsSender::PARTY, $sent['service']);
            JsonSchemaContract::assertMatches(self::PARTY_SCHEMAS . $sent['routingKey'] . '.json', json_decode($sent['payload'], true, flags: \JSON_THROW_ON_ERROR));
        }
    }

    #[Test]
    public function party_is_reached_and_answers_come_back_at_the_configured_addresses(): void
    {
        $addresses = new ModuleAddresses(['party' => 'master_data', 'crm' => 'sales']);
        $ecotone = CrmTestSupport::bootstrap(distributedBus: $bus = new RecordingDistributedBus(), addresses: $addresses);
        $leads = CrmTestSupport::leads($ecotone);
        Leads::qualified($leads, $lead = LeadId::random());
        $leads->convert(Leads::convert($lead));

        $ecotone->run(CrmConfig::PARTY_COMMANDS, ExecutionPollingMetadata::createWithFinishWhenNoMessages()->withStopOnError(true));

        self::assertSame(['master_data'], array_column($bus->sentCommands, 'service'));
        self::assertSame('sales', json_decode($bus->sentCommands[0]['payload'], true, flags: \JSON_THROW_ON_ERROR)['replyTo']['service']);
    }

    #[Test]
    public function crm_reads_every_answer_party_s_schema_allows(): void
    {
        $schemaFile = self::PARTY_SCHEMAS . 'party.command_outcome.json';
        $schema = json_decode((string) file_get_contents($schemaFile), true, flags: \JSON_THROW_ON_ERROR);
        self::assertContains('outcome', $schema['required'], 'Party requires what CRM reads');
        self::assertEqualsCanonicalizing(['registered', 'role_added', 'refused'], $schema['properties']['outcome']['enum'], 'the outcomes CRM tells apart');

        foreach (JsonSchemaContract::examples($schemaFile) as $example) {
            JsonSchemaContract::assertMatches($schemaFile, $example);
            $ecotone = CrmTestSupport::bootstrap();
            Leads::qualified(CrmTestSupport::leads($ecotone), $lead = LeadId::random());
            CrmTestSupport::leads($ecotone)->convert(Leads::convert($lead));
            $ecotone->getRecordedEvents();

            Leads::answerRegistration($ecotone, $lead, answer: $example);

            $expected = $example['outcome'] === 'refused' ? LeadConversionRefused::class : LeadConverted::class;
            self::assertNotSame([], array_filter($ecotone->getRecordedEvents(), static fn(object $event): bool => $event instanceof $expected), $example['outcome']);
        }
    }
}
