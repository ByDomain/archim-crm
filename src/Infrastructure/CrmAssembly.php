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
use ArchIM\Messaging\Assembly\ModuleAssembly;
use ArchIM\Messaging\Republication\RepublishableHistory;
use ArchIM\PersonalData\PersonalDataKeys;
use Interop\Queue\ConnectionFactory;

/**
 * CRM as a runtime assembles it (ADR 0024): its namespace, its ports with their defaults, its channels, the tables its
 * migration creates and its history to re-publish.
 */
final class CrmAssembly implements ModuleAssembly
{
    public const string NAME = 'crm';

    public function name(): string
    {
        return self::NAME;
    }

    public function namespaces(): array
    {
        return ['ArchIM\Crm'];
    }

    /**
     * The pipeline of opportunities, the customer's (none by default), and CRM's keys of personal data under a service
     * id of its own.
     */
    public function ports(): array
    {
        return [
            Pipeline::class => Pipeline::class,
            CrmPersonalDataKeys::SERVICE => PersonalDataKeys::class,
        ];
    }

    public function port(string $id, ConnectionFactory $connectionFactory): object
    {
        return match ($id) {
            Pipeline::class => new EmptyPipeline(),
            CrmPersonalDataKeys::SERVICE => CrmPersonalDataKeys::in($connectionFactory),
            default => throw new \InvalidArgumentException(\sprintf('CRM has no port %s', $id)),
        };
    }

    /** `crm.party_events` and `crm.party_commands`, the commands to Party forwarded from it. */
    public function extensionObjects(): array
    {
        return CrmConfig::extensionObjects();
    }

    /**
     * The tables read before their events or projections may have run: the keys of personal data, the parties CRM
     * knows (read by commands and by erasures), and the read models the HTTP API lists before there is anything.
     */
    public function schemaSql(): array
    {
        return [
            ...CrmPersonalDataKeys::schemaSql(),
            ...CrmParties::schemaSql(),
            ...TimelineProjection::schemaSql(),
            ...ConsentsProjection::schemaSql(),
            ...OpportunitiesProjection::schemaSql(),
            ...LeadsProjection::schemaSql(),
        ];
    }

    public function republishableHistory(): RepublishableHistory
    {
        return CrmHistory::republishable();
    }
}
