<?php

declare(strict_types=1);

namespace ArchIM\Crm\Infrastructure;

use ArchIM\Crm\Infrastructure\Config\CrmConfig;
use ArchIM\Crm\Infrastructure\Party\CrmParties;
use ArchIM\Crm\Infrastructure\PersonalData\CrmPersonalDataKeys;
use ArchIM\Crm\Infrastructure\PublicEvent\CrmHistory;
use ArchIM\Crm\Infrastructure\ReadModel\ConsentsProjection;
use ArchIM\Crm\Infrastructure\ReadModel\LeadsProjection;
use ArchIM\Crm\Infrastructure\ReadModel\OpportunitiesProjection;
use ArchIM\Crm\Infrastructure\ReadModel\TimelineProjection;
use ArchIM\Crm\Opportunity\EmptyPipeline;
use ArchIM\Crm\Opportunity\Pipeline;
use ArchIM\Crm\Opportunity\StageName;
use ArchIM\PersonalData\DbalPersonalDataKeys;
use ArchIM\PersonalData\PersonalDataKeys;
use Ecotone\Dbal\DbalBackedMessageChannelBuilder;
use Enqueue\Dbal\DbalConnectionFactory;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class CrmAssemblyTest extends TestCase
{
    /** A customer that has configured no stages has none: no opportunity opens until it does. */
    #[Test]
    public function the_pipeline_is_a_port_with_no_stage_by_default(): void
    {
        $pipeline = new CrmAssembly()->port(Pipeline::class, self::connectionFactory());

        self::assertInstanceOf(EmptyPipeline::class, $pipeline);
        self::assertNull($pipeline->stage(StageName::of('negotiation')));
    }

    /** Its own service id: next to Party in one kernel, CRM's keys are not Party's (ADR 0011). */
    #[Test]
    public function the_keys_of_personal_data_are_crms_own(): void
    {
        $assembly = new CrmAssembly();

        self::assertSame([Pipeline::class => Pipeline::class, 'crm.personal_data_keys' => PersonalDataKeys::class], $assembly->ports());
        self::assertSame('crm.personal_data_keys', CrmPersonalDataKeys::SERVICE);
        self::assertInstanceOf(DbalPersonalDataKeys::class, $assembly->port(CrmPersonalDataKeys::SERVICE, self::connectionFactory()));
    }

    #[Test]
    public function a_service_id_that_is_not_a_port_has_no_default(): void
    {
        $this->expectExceptionMessage('CRM has no port ' . EmptyPipeline::class);

        new CrmAssembly()->port(EmptyPipeline::class, self::connectionFactory());
    }

    #[Test]
    public function the_module_is_reached_at_its_name_and_resolved_from_its_namespace(): void
    {
        $assembly = new CrmAssembly();

        self::assertSame('crm', $assembly->name());
        self::assertSame(['ArchIM\Crm'], $assembly->namespaces());
    }

    /** Party's public events on a channel of its own, and the commands to Party written before they are forwarded. */
    #[Test]
    public function its_channels_receive_partys_events_and_hold_the_commands_to_party(): void
    {
        $channels = array_map(static fn(object $channel): string => $channel instanceof DbalBackedMessageChannelBuilder ? $channel->getMessageChannelName() : $channel::class, new CrmAssembly()->extensionObjects());

        self::assertSame([CrmConfig::PARTY_EVENTS, CrmConfig::PARTY_COMMANDS], \array_slice($channels, 0, 2));
        self::assertEquals(CrmConfig::extensionObjects(), new CrmAssembly()->extensionObjects());
    }

    /** Every statement of each table read before its events or projection arrive, its indexes too. */
    #[Test]
    public function its_migration_creates_the_tables_read_before_their_events(): void
    {
        self::assertSame(
            [
                ...CrmPersonalDataKeys::schemaSql(),
                ...CrmParties::schemaSql(),
                ...TimelineProjection::schemaSql(),
                ...ConsentsProjection::schemaSql(),
                ...OpportunitiesProjection::schemaSql(),
                ...LeadsProjection::schemaSql(),
            ],
            new CrmAssembly()->schemaSql(),
        );
    }

    #[Test]
    public function it_re_publishes_its_history(): void
    {
        self::assertEquals(CrmHistory::republishable(), new CrmAssembly()->republishableHistory());
    }

    private static function connectionFactory(): DbalConnectionFactory
    {
        return new DbalConnectionFactory('pgsql://archim:archim@localhost:1/none');
    }
}
