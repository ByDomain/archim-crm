<?php

declare(strict_types=1);

namespace ArchIM\Crm\Infrastructure\Distributed;

use ArchIM\Crm\Event\LeadConversionRequested;
use ArchIM\Crm\Event\OpportunityWon;
use ArchIM\Crm\Infrastructure\Config\CrmConfig;
use ArchIM\Crm\Infrastructure\Converter\StoredValues;
use ArchIM\Crm\PublishedLanguage\Distributed\CrmReplies;
use ArchIM\Messaging\ModuleAddresses;
use Ecotone\Messaging\Attribute\Asynchronous;
use Ecotone\Messaging\Attribute\Parameter\Reference;
use Ecotone\Messaging\Conversion\MediaType;
use Ecotone\Modelling\Attribute\EventHandler;
use Ecotone\Modelling\DistributedBus;

/**
 * Sends the commands CRM gives Party over the Distributed Bus (ADR 0012), as JSON in Party's published language
 * (`party.register_person`, `party.register_organization`, `party.add_role`), each with the `replyTo` its answer comes
 * back to. Asynchronous on the DBAL channel `crm.party_commands`, so a command leaves only after the change that sends
 * it committed and waits there while the broker is down (a forwarding channel, `OutboxConfig::forwarding()`); the
 * event on it stays sealed. The command itself carries the prospect's name in plain text, as Party needs it.
 *
 * Party is reached, and the answers come back to CRM, at the addresses of the kernels they run in (`ModuleAddresses`,
 * ADR 0024), by default their names.
 */
final readonly class PartyCommandsSender
{
    public const string PARTY = 'party';
    public const string REGISTER_PERSON = 'party.register_person';
    public const string REGISTER_ORGANIZATION = 'party.register_organization';
    public const string ADD_ROLE = 'party.add_role';
    public const string CLIENT = 'client';

    public function __construct(private ModuleAddresses $addresses = new ModuleAddresses()) {}

    #[Asynchronous(CrmConfig::PARTY_COMMANDS)]
    #[EventHandler(listenTo: LeadConversionRequested::NAME, endpointId: 'crm.party_commands.register')]
    public function register(LeadConversionRequested $event, #[Reference] DistributedBus $distributedBus): void
    {
        $prospect = $event->prospect;
        if ($prospect->erased) {
            throw new \LogicException(\sprintf('Lead %s cannot be registered: its personal data was erased', $event->leadId));
        }
        $replyTo = $this->replyTo(CrmReplies::LEAD_PARTY_REGISTERED, ['leadId' => (string) $event->leadId]);
        [$name, $command] = $prospect->isPerson()
            ? [self::REGISTER_PERSON, ['firstName' => $prospect->firstName, 'lastName' => $prospect->lastName]]
            : [self::REGISTER_ORGANIZATION, ['name' => $prospect->name]];

        $this->send($distributedBus, $name, ['partyId' => (string) $event->party, ...$command, 'registeredAt' => StoredValues::date($event->requestedAt), 'replyTo' => $replyTo]);
    }

    #[Asynchronous(CrmConfig::PARTY_COMMANDS)]
    #[EventHandler(listenTo: OpportunityWon::NAME, endpointId: 'crm.party_commands.make_client')]
    public function makeClient(OpportunityWon $event, #[Reference] DistributedBus $distributedBus): void
    {
        $this->send($distributedBus, self::ADD_ROLE, [
            'partyId' => (string) $event->party,
            'role' => self::CLIENT,
            'addedAt' => StoredValues::date($event->wonAt),
            'replyTo' => $this->replyTo(CrmReplies::OPPORTUNITY_CLIENT_ROLE, ['opportunityId' => (string) $event->opportunityId]),
        ]);
    }

    /**
     * @param array<string, string> $target
     *
     * @return array{routingKey: string, target: array<string, string>, service: string}
     */
    private function replyTo(string $routingKey, array $target): array
    {
        return ['routingKey' => $routingKey, 'target' => $target, 'service' => $this->addresses->of(CrmReplies::SERVICE)];
    }

    /** @param array<string, mixed> $command */
    private function send(DistributedBus $distributedBus, string $name, array $command): void
    {
        $distributedBus->sendCommand($this->addresses->of(self::PARTY), $name, json_encode($command, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES), MediaType::APPLICATION_JSON);
    }
}
