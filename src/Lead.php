<?php

declare(strict_types=1);

namespace ArchIM\Crm;

use ArchIM\Crm\Event\LeadCaptured;
use ArchIM\Crm\Event\LeadConversionRefused;
use ArchIM\Crm\Event\LeadConversionRequested;
use ArchIM\Crm\Event\LeadConverted;
use ArchIM\Crm\Event\LeadDisqualified;
use ArchIM\Crm\Event\LeadPersonalDataErased;
use ArchIM\Crm\Event\LeadQualified;
use ArchIM\Crm\Lead\DisqualificationReason;
use ArchIM\Crm\Lead\LeadStatus;
use ArchIM\Crm\Lead\ProposedOpportunity;
use ArchIM\Crm\Lead\Prospect;
use ArchIM\Crm\Opportunity\Pipeline;
use ArchIM\Crm\Party\KnownParties;
use ArchIM\Crm\PublishedLanguage\Command\CaptureLead;
use ArchIM\Crm\PublishedLanguage\Command\ConvertLead;
use ArchIM\Crm\PublishedLanguage\Command\ConvertLeadToKnownParty;
use ArchIM\Crm\PublishedLanguage\Command\DisqualifyLead;
use ArchIM\Crm\PublishedLanguage\Command\EraseLeadPersonalData;
use ArchIM\Crm\PublishedLanguage\Command\QualifyLead;
use ArchIM\Crm\PublishedLanguage\Distributed\CrmReplies;
use ArchIM\Crm\PublishedLanguage\Exception\LeadNotAllowed;
use ArchIM\Crm\PublishedLanguage\LeadGateway;
use ArchIM\Crm\PublishedLanguage\LeadId;
use ArchIM\Crm\PublishedLanguage\PartyId;
use ArchIM\Messaging\Reply\ReplyTo;
use Ecotone\EventSourcing\Attribute\AggregateType;
use Ecotone\EventSourcing\Attribute\Stream;
use Ecotone\Messaging\Attribute\Parameter\Payload;
use Ecotone\Messaging\Attribute\Parameter\Reference;
use Ecotone\Modelling\Attribute\CommandHandler;
use Ecotone\Modelling\Attribute\Distributed;
use Ecotone\Modelling\Attribute\EventSourcingAggregate;
use Ecotone\Modelling\Attribute\EventSourcingHandler;
use Ecotone\Modelling\Attribute\Identifier;
use Ecotone\Modelling\WithAggregateVersioning;

/**
 * A prospect not yet a party, worked towards a conversion: captured, qualified or disqualified, then converted into a
 * party. Its data is its own, sealed with the key of the party it becomes (ADR 0011), so that once converted through
 * Party it is erased with that party. A conversion registers the party in Party with a command over the Distributed Bus
 * and waits for the answer (ADR 0012); answers come at least once, so a lead converted takes any later answer as done.
 * A lead may instead turn out to be a party CRM knows: it is converted at once, and its own data is erased.
 */
#[EventSourcingAggregate]
#[Stream(self::STREAM)]
#[AggregateType(self::AGGREGATE_TYPE)]
final class Lead
{
    use WithAggregateVersioning;

    public const string STREAM = 'crm_lead';
    public const string AGGREGATE_TYPE = 'crm_lead';
    private const string REGISTERED = 'registered';
    private const string REFUSED = 'refused';

    #[Identifier]
    private LeadId $leadId;

    private PartyId $prospectId;

    private Prospect $prospect;

    private LeadStatus $status;

    private ?DisqualificationReason $disqualifiedFor = null;

    private ?LeadConversionRequested $conversion = null;

    private bool $erased = false;

    /** @return list<object> */
    #[CommandHandler(LeadGateway::CAPTURE)]
    public static function capture(#[Payload] CaptureLead $command): array
    {
        return [new LeadCaptured($command->leadId, $command->leadId->partyItBecomes(), $command->prospect, $command->capturedAt)];
    }

    /** @return list<object> */
    #[CommandHandler(LeadGateway::QUALIFY)]
    public function qualify(#[Payload] QualifyLead $command): array
    {
        return match ($this->status) {
            LeadStatus::Captured => [new LeadQualified($this->leadId, $command->qualifiedAt)],
            LeadStatus::Qualified => [],
            default => throw $this->notAllowed('qualified'),
        };
    }

    /** @return list<object> */
    #[CommandHandler(LeadGateway::DISQUALIFY)]
    public function disqualify(#[Payload] DisqualifyLead $command): array
    {
        return match ($this->status) {
            LeadStatus::Captured, LeadStatus::Qualified => [new LeadDisqualified($this->leadId, $command->reason, $command->disqualifiedAt)],
            LeadStatus::Disqualified => $this->disqualifiedFor?->equals($command->reason) === true ? [] : throw $this->notAllowed('disqualified for another reason'),
            default => throw $this->notAllowed('disqualified'),
        };
    }

    /** @return list<object> */
    #[CommandHandler(LeadGateway::CONVERT)]
    public function convert(#[Payload] ConvertLead $command, #[Reference] Pipeline $pipeline): array
    {
        $this->assertConvertible($command->opportunity, $pipeline);
        if ($this->erased || $this->prospect->erased) {
            throw new LeadNotAllowed(\sprintf('Lead %s has no data left to register: its personal data was erased', $this->leadId));
        }

        return [new LeadConversionRequested($this->leadId, $this->prospectId, $this->prospect, $command->opportunity, $command->convertedAt)];
    }

    /** @return list<object> */
    #[CommandHandler(LeadGateway::CONVERT_TO_KNOWN_PARTY)]
    public function convertToKnownParty(#[Payload] ConvertLeadToKnownParty $command, #[Reference] KnownParties $parties, #[Reference] Pipeline $pipeline): array
    {
        $this->assertConvertible($command->opportunity, $pipeline);
        if (!$parties->isKnown($command->party)) {
            throw new LeadNotAllowed(\sprintf('Party %s is not known to CRM', $command->party));
        }

        return [new LeadConverted($this->leadId, $command->party, false, $parties->isPerson($command->party), $command->opportunity, $this->leadId->opportunityItOpens(), $command->convertedAt)];
    }

    /**
     * Party's answer to the registration (`party.command_outcome`). A refusal after the lead was converted is taken as
     * done: Party compares a repeated registration with the party as it is now (ADR 0012).
     *
     * @param array{outcome: string, reason?: ?string} $outcome
     *
     * @return list<object>
     */
    #[Distributed]
    #[CommandHandler(CrmReplies::LEAD_PARTY_REGISTERED, endpointId: 'crm.lead.receive_party_registered', identifierMetadataMapping: ['leadId' => ReplyTo::TARGET_HEADER_PREFIX . 'leadId'])]
    public function partyRegistered(array $outcome): array
    {
        if ($this->status !== LeadStatus::Converting || $this->conversion === null) {
            return [];
        }

        return match ($outcome['outcome']) {
            self::REGISTERED => [new LeadConverted($this->leadId, $this->prospectId, true, $this->prospect->isPerson(), $this->conversion->opportunity, $this->leadId->opportunityItOpens(), $this->conversion->requestedAt)],
            self::REFUSED => [new LeadConversionRefused($this->leadId, (string) ($outcome['reason'] ?? ''))],
            default => throw new \UnexpectedValueException(\sprintf('Not an answer to a registration: %s', $outcome['outcome'])),
        };
    }

    /** @return list<object> */
    #[CommandHandler(LeadGateway::ERASE_PERSONAL_DATA)]
    public function erasePersonalData(#[Payload] EraseLeadPersonalData $command): array
    {
        if ($this->erased) {
            return [];
        }
        if (\in_array($this->status, [LeadStatus::Converting, LeadStatus::Converted], true)) {
            throw new LeadNotAllowed(\sprintf('Lead %s is %s: the personal data of the party it becomes is erased in Party', $this->leadId, $this->status->value));
        }

        return [new LeadPersonalDataErased($this->leadId, $this->prospectId, $command->erasedAt)];
    }

    #[EventSourcingHandler]
    public function applyCaptured(LeadCaptured $event): void
    {
        $this->leadId = $event->leadId;
        $this->prospectId = $event->prospectId;
        $this->prospect = $event->prospect;
        $this->status = LeadStatus::Captured;
    }

    #[EventSourcingHandler]
    public function applyQualified(LeadQualified $event): void
    {
        $this->status = LeadStatus::Qualified;
    }

    #[EventSourcingHandler]
    public function applyDisqualified(LeadDisqualified $event): void
    {
        $this->status = LeadStatus::Disqualified;
        $this->disqualifiedFor = $event->reason;
    }

    #[EventSourcingHandler]
    public function applyConversionRequested(LeadConversionRequested $event): void
    {
        $this->status = LeadStatus::Converting;
        $this->conversion = $event;
    }

    #[EventSourcingHandler]
    public function applyConverted(LeadConverted $event): void
    {
        $this->status = LeadStatus::Converted;
        $this->erased = $this->erased || !$event->registered;
    }

    #[EventSourcingHandler]
    public function applyConversionRefused(LeadConversionRefused $event): void
    {
        $this->status = LeadStatus::Qualified;
        $this->conversion = null;
    }

    #[EventSourcingHandler]
    public function applyPersonalDataErased(LeadPersonalDataErased $event): void
    {
        $this->erased = true;
    }

    private function assertConvertible(ProposedOpportunity $opportunity, Pipeline $pipeline): void
    {
        if ($this->status !== LeadStatus::Qualified) {
            throw new LeadNotAllowed(\sprintf('Lead %s is %s: only a qualified lead is converted', $this->leadId, $this->status->value));
        }
        if ($pipeline->stage($opportunity->stage) === null) {
            throw new LeadNotAllowed(\sprintf('Stage %s is not in the pipeline', $opportunity->stage));
        }
    }

    private function notAllowed(string $what): LeadNotAllowed
    {
        return new LeadNotAllowed(\sprintf('Lead %s is %s: it is not %s', $this->leadId, $this->status->value, $what));
    }
}
