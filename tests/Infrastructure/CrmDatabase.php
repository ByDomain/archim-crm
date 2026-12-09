<?php

declare(strict_types=1);

namespace ArchIM\Crm\Infrastructure;

use ArchIM\Crm\Consent;
use ArchIM\Crm\Fixtures\Opportunities;
use ArchIM\Crm\Fixtures\RecordingDistributedBus;
use ArchIM\Crm\Infrastructure\Config\CrmConfig;
use ArchIM\Crm\Infrastructure\Converter\ConsentEventConverters;
use ArchIM\Crm\Infrastructure\Converter\ConsentIdConverter;
use ArchIM\Crm\Infrastructure\Converter\InteractionEventConverters;
use ArchIM\Crm\Infrastructure\Converter\InteractionIdConverter;
use ArchIM\Crm\Infrastructure\Converter\LeadEventConverters;
use ArchIM\Crm\Infrastructure\Converter\LeadIdConverter;
use ArchIM\Crm\Infrastructure\Converter\OpportunityEventConverters;
use ArchIM\Crm\Infrastructure\Converter\OpportunityIdConverter;
use ArchIM\Crm\Infrastructure\Converter\PartyCommandsChannelConverter;
use ArchIM\Crm\Infrastructure\Distributed\PartyCommandsSender;
use ArchIM\Crm\Infrastructure\Party\CrmParties;
use ArchIM\Crm\Infrastructure\PersonalData\CrmPersonalDataKeys;
use ArchIM\Crm\Infrastructure\PersonalData\LeadPersonalData;
use ArchIM\Crm\Infrastructure\PublicEvent\CrmHistory;
use ArchIM\Crm\Infrastructure\PublicEvent\CrmPublicEventTranslator;
use ArchIM\Crm\Infrastructure\ReadModel\ConsentsProjection;
use ArchIM\Crm\Infrastructure\ReadModel\DbalCrmQueries;
use ArchIM\Crm\Infrastructure\ReadModel\LeadsProjection;
use ArchIM\Crm\Infrastructure\ReadModel\OpportunitiesProjection;
use ArchIM\Crm\Infrastructure\ReadModel\TimelineInteractions;
use ArchIM\Crm\Infrastructure\ReadModel\TimelineProjection;
use ArchIM\Crm\Interaction;
use ArchIM\Crm\Interaction\KnownInteractions;
use ArchIM\Crm\Lead;
use ArchIM\Crm\Lead\LeadConversion;
use ArchIM\Crm\Opportunity;
use ArchIM\Crm\Opportunity\Pipeline;
use ArchIM\Crm\Party\KnownParties;
use ArchIM\Crm\PublishedLanguage\ConsentGateway;
use ArchIM\Crm\PublishedLanguage\InteractionGateway;
use ArchIM\Crm\PublishedLanguage\LeadGateway;
use ArchIM\Crm\PublishedLanguage\OpportunityGateway;
use ArchIM\Crm\ReadModel\CrmQueriesGateway;
use ArchIM\Infrastructure\Converter\JsonArrayConverter;
use ArchIM\Messaging\Outbox\OutboxConfig;
use ArchIM\Messaging\Outbox\PublicEventOutbox;
use ArchIM\Messaging\Recoverability\ErrorHandlingConfig;
use ArchIM\Messaging\Republication\PublicEventRepublication;
use ArchIM\Messaging\Republication\RepublicationGateway;
use ArchIM\Messaging\Republication\RepublishableHistories;
use ArchIM\Messaging\Republication\RepublishedPublicEventReceiver;
use ArchIM\PersonalData\PersonalDataKeys;
use ArchIM\Testing\ShortReceiveTimeout;
use Doctrine\DBAL\Connection;
use Ecotone\Dbal\Configuration\DbalConfiguration;
use Ecotone\Dbal\DbalConnection;
use Ecotone\EventSourcing\EventSourcingConfiguration;
use Ecotone\Lite\EcotoneLite;
use Ecotone\Lite\Test\FlowTestSupport;
use Ecotone\Messaging\Config\ModulePackageList;
use Ecotone\Messaging\Config\ServiceConfiguration;
use Ecotone\Messaging\Endpoint\ExecutionPollingMetadata;
use Ecotone\Messaging\Handler\Recoverability\RetryTemplateBuilder;
use Ecotone\Modelling\DistributedBus;
use Enqueue\Dbal\DbalConnectionFactory;
use PHPUnit\Framework\Assert;
use PHPUnit\Framework\TestCase;

/**
 * CRM as it runs in its deployment, for the integration tests: the interaction stream in the PDO event store with its
 * personal data sealed by CRM's own keys, the timeline read model, CRM's record of Party's parties with its receivers,
 * the public event outbox and the `crm.party_events` DBAL channel, all on one connection. The Distributed Bus the
 * outbox forwards to is recorded.
 */
final class CrmDatabase
{
    private static ?DbalConnectionFactory $previous = null;

    public static function databaseDsn(): string
    {
        return getenv('DATABASE_DSN') ?: 'pgsql://archim:archim@localhost:55432/archim_test';
    }

    /** Skips the test locally (fails it in CI) when PostgreSQL is not reachable. */
    public static function requireDatabase(TestCase $test): void
    {
        try {
            self::connection()->executeQuery('SELECT 1');
        } catch (\Throwable $exception) {
            if (getenv('CI') !== false) {
                TestCase::fail('PostgreSQL is not available in CI: ' . $exception->getMessage());
            }
            TestCase::markTestSkipped('PostgreSQL is not available: ' . $exception->getMessage());
        }
    }

    /**
     * @param bool $errorHandling the deployment's error handling (`ErrorHandlingConfig`), with retries of a second
     *                            and two attempts before the dead letter, so that a test sees where a failure ends
     */
    public static function bootstrap(RecordingDistributedBus $distributedBus = new RecordingDistributedBus(), bool $errorHandling = false): FlowTestSupport
    {
        // PHPUnit keeps every test, and the Ecotone it holds, until the run ends: the previous test's connection is
        // closed here, or the integration suite runs out of PostgreSQL's connections
        self::$previous?->createContext()->getDbalConnection()->close();
        $connectionFactory = self::$previous = new DbalConnectionFactory(self::databaseDsn());
        self::migrate();
        $keys = CrmPersonalDataKeys::in($connectionFactory);
        $parties = new CrmParties($connectionFactory);
        $leadConverters = new LeadEventConverters($keys);
        $opportunityConverters = new OpportunityEventConverters($keys);
        $services = [
            new InteractionEventConverters($keys),
            new InteractionIdConverter(),
            new ConsentEventConverters($keys),
            new ConsentIdConverter(),
            new ConsentsProjection($connectionFactory),
            $opportunityConverters,
            new OpportunityIdConverter(),
            new OpportunitiesProjection($connectionFactory),
            $leadConverters,
            new PartyCommandsChannelConverter($leadConverters, $opportunityConverters),
            new LeadIdConverter(),
            new LeadsProjection($connectionFactory),
            new LeadConversion(),
            new LeadPersonalData(),
            new PartyCommandsSender(),
            new CrmPublicEventTranslator(),
            new TimelineProjection($connectionFactory),
            new DbalCrmQueries($connectionFactory),
            $parties,
            new PublicEventOutbox(),
            new PublicEventRepublication(page: 3), // a small page, so that even a fresh database reads several
            new RepublishedPublicEventReceiver(),
            new JsonArrayConverter(),
        ];

        $configuration = ServiceConfiguration::createWithDefaults()
            ->withEnvironment('test')
            ->withServiceName('crm')
            ->withSkippedModulePackageNames(ModulePackageList::allPackagesExcept([ModulePackageList::DBAL_PACKAGE, ModulePackageList::EVENT_SOURCING_PACKAGE, ModulePackageList::ASYNCHRONOUS_PACKAGE]))
            ->withExtensionObjects(ShortReceiveTimeout::of([
                DbalConfiguration::createWithDefaults()->withTransactionOnCommandBus(true),
                EventSourcingConfiguration::createWithDefaults(),
                ...($errorHandling
                    ? [...OutboxConfig::extensionObjects(RetryTemplateBuilder::fixedBackOff(1)), ...ErrorHandlingConfig::extensionObjects(RetryTemplateBuilder::fixedBackOff(1)->maxRetryAttempts(2))]
                    : OutboxConfig::extensionObjects()),
                ...CrmConfig::extensionObjects(),
            ]));
        if ($errorHandling) {
            $configuration = ErrorHandlingConfig::withDefaultErrorChannel($configuration);
        }

        return EcotoneLite::bootstrapFlowTesting(
            classesToResolve: [...self::eventClasses(), Interaction::class, InteractionGateway::class, Consent::class, ConsentGateway::class, Opportunity::class, OpportunityGateway::class, Lead::class, LeadGateway::class, CrmQueriesGateway::class, RepublicationGateway::class, ...array_map(get_class(...), $services)],
            containerOrAvailableServices: [
                ...$services,
                KnownParties::class => $parties,
                KnownInteractions::class => new TimelineInteractions($connectionFactory),
                Pipeline::class => Opportunities::pipeline(),
                PersonalDataKeys::class => $keys,
                RepublishableHistories::class => new RepublishableHistories(CrmHistory::republishable()),
                DbalConnectionFactory::class => $connectionFactory,
                DistributedBus::class => $distributedBus,
            ],
            configuration: $configuration,
            addInMemoryStateStoredRepository: false,
            addInMemoryEventSourcedRepository: false,
        );
    }

    /** What the module's migration will do: the tables commands and erasures read before their events arrive. */
    public static function migrate(): void
    {
        foreach ([...CrmPersonalDataKeys::schemaSql(), ...CrmParties::schemaSql(), ...TimelineProjection::schemaSql(), ...ConsentsProjection::schemaSql(), ...OpportunitiesProjection::schemaSql(), ...LeadsProjection::schemaSql()] as $statement) {
            self::connection()->executeStatement($statement);
        }
    }

    public static function drain(FlowTestSupport $ecotone, string $channel): void
    {
        $ecotone->run($channel, ExecutionPollingMetadata::createWithFinishWhenNoMessages()->withStopOnError(true));
    }

    public static function clearChannel(string $channel): void
    {
        try {
            self::connection()->executeStatement('DELETE FROM enqueue WHERE queue = ?', [$channel]);
        } catch (\Doctrine\DBAL\Exception\TableNotFoundException) {
        }
    }

    /**
     * Messages waiting in an outbox channel.
     *
     * @return list<array{name: string, eventId: string, occurredAt: int, payload: array<string, mixed>, consumer: ?string}>
     */
    public static function waitingIn(string $channel): array
    {
        try {
            $rows = self::connection()->fetchAllAssociative('SELECT body, properties FROM enqueue WHERE queue = ? ORDER BY published_at, id', [$channel]);
        } catch (\Doctrine\DBAL\Exception\TableNotFoundException) {
            return [];
        }

        return array_map(static function (array $row): array {
            $headers = json_decode($row['properties'], true, flags: \JSON_THROW_ON_ERROR);

            return [
                'name' => $headers['public.name'],
                'eventId' => $headers['public.eventId'],
                'occurredAt' => (int) $headers['public.occurredAt'],
                'payload' => json_decode($row['body'], true, flags: \JSON_THROW_ON_ERROR),
                'consumer' => $headers[PublicEventRepublication::CONSUMER] ?? null,
            ];
        }, $rows);
    }

    /**
     * The stored payloads of an aggregate as text; never empty, so that what is checked not to be in them is checked.
     * Each event is stored under its `#[NamedEvent]` name, never its class.
     */
    public static function storedEventsOf(string $stream, string $aggregateId): string
    {
        $table = self::connection()->fetchOne('SELECT stream_name FROM event_streams WHERE real_stream_name = ?', [$stream]);
        $payloads = $table === false ? [] : self::connection()->fetchFirstColumn(\sprintf('SELECT payload::text FROM %s WHERE metadata->>\'_aggregate_id\' = ?', $table), [$aggregateId]);
        Assert::assertNotSame([], $payloads, \sprintf('No events of %s in stream %s', $aggregateId, $stream));
        foreach (self::connection()->fetchFirstColumn(\sprintf('SELECT event_name FROM %s WHERE metadata->>\'_aggregate_id\' = ?', $table), [$aggregateId]) as $name) {
            Assert::assertMatchesRegularExpression('/^crm\.[a-z_]+$/', $name, 'stored under its name, never its class');
        }

        return implode("\n", $payloads);
    }

    public static function connection(): Connection
    {
        return DbalConnection::fromDsn(self::databaseDsn())->createContext()->getDbalConnection();
    }

    /**
     * The module's private events, so that Ecotone stores them under their `#[NamedEvent]` names, as a deployment that
     * scans the namespace does; an event class Ecotone has not resolved is stored under its class name.
     *
     * @return list<class-string>
     */
    private static function eventClasses(): array
    {
        return array_map(static fn(string $file): string => 'ArchIM\\Crm\\Event\\' . basename($file, '.php'), glob(__DIR__ . '/../../src/Event/*.php') ?: []);
    }
}
