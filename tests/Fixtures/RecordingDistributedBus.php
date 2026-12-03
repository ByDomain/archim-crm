<?php

declare(strict_types=1);

namespace ArchIM\Crm\Fixtures;

use Ecotone\Messaging\Conversion\MediaType;
use Ecotone\Modelling\DistributedBus;

/** The Distributed Bus of a CRM deployment, recorded: what the outbox forwarder publishes, as it would travel. */
final class RecordingDistributedBus implements DistributedBus
{
    /** @var list<array{routingKey: string, payload: string, metadata: array<string, mixed>}> */
    public array $published = [];

    /** @var list<array{service: string, routingKey: string, payload: string, mediaType: string, metadata: array<string, mixed>}> */
    public array $sentCommands = [];

    public function publishEvent(string $routingKey, string $event, string $sourceMediaType = MediaType::TEXT_PLAIN, array $metadata = []): void
    {
        $this->published[] = ['routingKey' => $routingKey, 'payload' => $event, 'metadata' => $metadata];
    }

    /** While true, sending fails as it does with the broker down. */
    public bool $brokerDown = false;

    /** Commands to Party (ADR 0012), and a re-publication's probe of the consumer and the history (ADR 0010). */
    public function sendCommand(string $targetServiceName, string $routingKey, string $command, string $sourceMediaType = MediaType::TEXT_PLAIN, array $metadata = []): void
    {
        if ($this->brokerDown) {
            throw new \RuntimeException('The broker is down');
        }
        $this->sentCommands[] = ['service' => $targetServiceName, 'routingKey' => $routingKey, 'payload' => $command, 'mediaType' => $sourceMediaType, 'metadata' => $metadata];
    }

    public function convertAndSendCommand(string $targetServiceName, string $routingKey, object|array $command, array $metadata = []): void
    {
        throw new \LogicException('CRM sends no commands through convertAndSendCommand');
    }

    public function convertAndPublishEvent(string $routingKey, object|array $event, array $metadata = []): void
    {
        throw new \LogicException('Not used by the outbox');
    }

    public function sendMessage(string $targetServiceName, string $targetChannelName, string $payload, string $sourceMediaType = MediaType::TEXT_PLAIN, array $metadata = []): void
    {
        throw new \LogicException('CRM sends no messages');
    }
}
