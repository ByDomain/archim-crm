<?php

declare(strict_types=1);

namespace ArchIM\Crm\Infrastructure\Converter;

use ArchIM\Crm\Event\LeadCaptured;
use ArchIM\Crm\Event\LeadConversionRefused;
use ArchIM\Crm\Event\LeadConversionRequested;
use ArchIM\Crm\Event\LeadConverted;
use ArchIM\Crm\Event\LeadDisqualified;
use ArchIM\Crm\Event\LeadPersonalDataErased;
use ArchIM\Crm\Event\LeadQualified;
use ArchIM\Crm\Lead\DisqualificationReason;
use ArchIM\Crm\Lead\ProposedOpportunity;
use ArchIM\Crm\Lead\Prospect;
use ArchIM\Crm\Opportunity\StageName;
use ArchIM\Crm\PublishedLanguage\LeadId;
use ArchIM\Crm\PublishedLanguage\OpportunityId;
use ArchIM\Crm\PublishedLanguage\PartyId;
use ArchIM\PersonalData\PersonalDataKeys;
use ArchIM\PersonalData\PersonalDataSeal;
use Ecotone\Messaging\Attribute\Converter;

/**
 * Hand-written converters of the events of the `crm_lead` stream, also used for `LeadConversionRequested` on the
 * `crm.party_commands` channel. The prospect's names are sealed with the key of the party the lead becomes, and the
 * title and next step of the opportunity it opens with the key of its party (ADR 0011); a forgotten key reads them
 * as erased. The kind of the prospect stays plain.
 */
final readonly class LeadEventConverters
{
    private PersonalDataSeal $seal;

    private SealedOpportunityText $text;

    public function __construct(PersonalDataKeys $keys)
    {
        $this->seal = new PersonalDataSeal($keys);
        $this->text = new SealedOpportunityText($this->seal);
    }

    #[Converter]
    public function fromCaptured(LeadCaptured $event): array
    {
        return ['leadId' => (string) $event->leadId, 'prospectId' => (string) $event->prospectId, 'prospect' => $this->fromProspect($event->prospectId, $event->prospect), 'capturedAt' => StoredValues::date($event->capturedAt)];
    }

    #[Converter]
    public function toCaptured(array $event): LeadCaptured
    {
        $prospectId = PartyId::ofString($event['prospectId']);

        return new LeadCaptured(LeadId::ofString($event['leadId']), $prospectId, $this->toProspect($prospectId, $event['prospect']), StoredValues::toDate($event['capturedAt']));
    }

    #[Converter]
    public function fromQualified(LeadQualified $event): array
    {
        return ['leadId' => (string) $event->leadId, 'qualifiedAt' => StoredValues::date($event->qualifiedAt)];
    }

    #[Converter]
    public function toQualified(array $event): LeadQualified
    {
        return new LeadQualified(LeadId::ofString($event['leadId']), StoredValues::toDate($event['qualifiedAt']));
    }

    #[Converter]
    public function fromDisqualified(LeadDisqualified $event): array
    {
        return ['leadId' => (string) $event->leadId, 'reason' => (string) $event->reason, 'disqualifiedAt' => StoredValues::date($event->disqualifiedAt)];
    }

    #[Converter]
    public function toDisqualified(array $event): LeadDisqualified
    {
        return new LeadDisqualified(LeadId::ofString($event['leadId']), DisqualificationReason::of($event['reason']), StoredValues::toDate($event['disqualifiedAt']));
    }

    #[Converter]
    public function fromConversionRequested(LeadConversionRequested $event): array
    {
        return [
            'leadId' => (string) $event->leadId,
            'party' => (string) $event->party,
            'prospect' => $this->fromProspect($event->party, $event->prospect),
            'opportunity' => $this->fromOpportunity($event->party, $event->opportunity),
            'requestedAt' => StoredValues::date($event->requestedAt),
        ];
    }

    #[Converter]
    public function toConversionRequested(array $event): LeadConversionRequested
    {
        $party = PartyId::ofString($event['party']);

        return new LeadConversionRequested(LeadId::ofString($event['leadId']), $party, $this->toProspect($party, $event['prospect']), $this->toOpportunity($party, $event['opportunity']), StoredValues::toDate($event['requestedAt']));
    }

    #[Converter]
    public function fromConverted(LeadConverted $event): array
    {
        return [
            'leadId' => (string) $event->leadId,
            'party' => (string) $event->party,
            'registered' => $event->registered,
            'person' => $event->person,
            'opportunity' => $this->fromOpportunity($event->party, $event->opportunity),
            'opportunityId' => (string) $event->opportunityId,
            'convertedAt' => StoredValues::date($event->convertedAt),
        ];
    }

    #[Converter]
    public function toConverted(array $event): LeadConverted
    {
        $party = PartyId::ofString($event['party']);

        return new LeadConverted(LeadId::ofString($event['leadId']), $party, $event['registered'], $event['person'], $this->toOpportunity($party, $event['opportunity']), OpportunityId::ofString($event['opportunityId']), StoredValues::toDate($event['convertedAt']));
    }

    #[Converter]
    public function fromConversionRefused(LeadConversionRefused $event): array
    {
        return ['leadId' => (string) $event->leadId, 'reason' => $event->reason];
    }

    #[Converter]
    public function toConversionRefused(array $event): LeadConversionRefused
    {
        return new LeadConversionRefused(LeadId::ofString($event['leadId']), $event['reason']);
    }

    #[Converter]
    public function fromPersonalDataErased(LeadPersonalDataErased $event): array
    {
        return ['leadId' => (string) $event->leadId, 'prospectId' => (string) $event->prospectId, 'erasedAt' => StoredValues::date($event->erasedAt)];
    }

    #[Converter]
    public function toPersonalDataErased(array $event): LeadPersonalDataErased
    {
        return new LeadPersonalDataErased(LeadId::ofString($event['leadId']), PartyId::ofString($event['prospectId']), StoredValues::toDate($event['erasedAt']));
    }

    /** @return array{kind: string, names: array<string, string>} */
    private function fromProspect(PartyId $prospectId, Prospect $prospect): array
    {
        if ($prospect->erased) {
            throw new \LogicException('An erased prospect is not stored again');
        }
        $names = $prospect->isPerson() ? ['firstName' => (string) $prospect->firstName, 'lastName' => (string) $prospect->lastName] : ['name' => (string) $prospect->name];

        return ['kind' => $prospect->kind, 'names' => $this->seal->seal($prospectId, $names)];
    }

    /** @param array{kind: string, names: array<string, string>} $stored */
    private function toProspect(PartyId $prospectId, array $stored): Prospect
    {
        $names = $this->seal->open($prospectId, $stored['names']);

        return match (true) {
            $names === null => Prospect::erased($stored['kind']),
            $stored['kind'] === Prospect::PERSON => Prospect::person($names['firstName'], $names['lastName']),
            default => Prospect::organization($names['name']),
        };
    }

    /** @return array<string, mixed> */
    private function fromOpportunity(PartyId $party, ProposedOpportunity $opportunity): array
    {
        return ['title' => $this->text->fromTitle($party, $opportunity->title), 'stage' => (string) $opportunity->stage, 'plan' => $this->text->fromPlan($party, $opportunity->plan)];
    }

    /** @param array<string, mixed> $stored */
    private function toOpportunity(PartyId $party, array $stored): ProposedOpportunity
    {
        return new ProposedOpportunity($this->text->toTitle($party, $stored['title']), StageName::of($stored['stage']), $this->text->toPlan($party, $stored['plan']));
    }
}
