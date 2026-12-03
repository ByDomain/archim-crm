<?php

declare(strict_types=1);

namespace ArchIM\Crm\Infrastructure\Config;

use ArchIM\Messaging\Outbox\OutboxConfig;
use Ecotone\Dbal\DbalBackedMessageChannelBuilder;
use Ecotone\Messaging\Channel\SimpleMessageChannelBuilder;
use Ecotone\Messaging\Conversion\MediaType;

/**
 * Channels of CRM, internal to it, so DBAL channels in CRM's database. The runtime package loads `extensionObjects()`
 * and runs their consumers (`ecotone:run <channel>`); model tests use `inMemory()` instead.
 *
 * - `crm.party_events` carries Party's public events CRM follows (`CrmParties`), received over the Distributed Bus, so
 *   that a failure is retried without blocking other consumers.
 * - `crm.party_commands` carries the commands CRM gives Party (`Distributed\PartyCommandsSender`), written in the
 *   transaction of the change that sends them. As JSON (`Converter\PartyCommandsChannelConverter`), so that personal
 *   data on it stays sealed (ADR 0011); the default PHP serialization would store it in plain text. A forwarding
 *   channel (`OutboxConfig::forwarding()`): its handler only hands the command to the broker, so a command waits there
 *   while the broker is down, retried every 30 seconds, never dead-lettered.
 */
final class CrmConfig
{
    public const string PARTY_EVENTS = 'crm.party_events';
    /** Commands to Party (ADR 0012), written in the transaction of the change that sends them. */
    public const string PARTY_COMMANDS = 'crm.party_commands';

    /** @return list<object> */
    public static function extensionObjects(): array
    {
        return [
            DbalBackedMessageChannelBuilder::create(self::PARTY_EVENTS),
            DbalBackedMessageChannelBuilder::create(self::PARTY_COMMANDS)->withDefaultConversionMediaType(MediaType::APPLICATION_JSON),
            OutboxConfig::forwarding(self::PARTY_COMMANDS),
        ];
    }

    /** @return list<object> */
    public static function inMemory(): array
    {
        return [SimpleMessageChannelBuilder::createQueueChannel(self::PARTY_EVENTS), SimpleMessageChannelBuilder::createQueueChannel(self::PARTY_COMMANDS)];
    }
}
