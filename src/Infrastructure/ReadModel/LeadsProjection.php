<?php

declare(strict_types=1);

namespace ArchIM\Crm\Infrastructure\ReadModel;

use ArchIM\Crm\Event\LeadCaptured;
use ArchIM\Crm\Event\LeadConversionRefused;
use ArchIM\Crm\Event\LeadConversionRequested;
use ArchIM\Crm\Event\LeadConverted;
use ArchIM\Crm\Event\LeadDisqualified;
use ArchIM\Crm\Event\LeadPersonalDataErased;
use ArchIM\Crm\Event\LeadQualified;
use ArchIM\Crm\Infrastructure\Converter\StoredValues;
use ArchIM\Crm\Lead;
use ArchIM\Crm\Lead\LeadStatus;
use Doctrine\DBAL\Connection;
use Ecotone\EventSourcing\Attribute\FromAggregateStream;
use Ecotone\EventSourcing\Attribute\ProjectionDelete;
use Ecotone\EventSourcing\Attribute\ProjectionInitialization;
use Ecotone\EventSourcing\Attribute\ProjectionReset;
use Ecotone\Modelling\Attribute\EventHandler;
use Ecotone\Projecting\Attribute\ProjectionV2;
use Interop\Queue\ConnectionFactory;

/**
 * Leads from the `crm_lead` stream (`crm_leads`): where each is, its prospect, and once converted its party and
 * opportunity. The prospect's names are personal data: cleared when the lead's are erased, when it is converted to a
 * party CRM knew, and by `CrmParties` when Party erases the party it became (ADR 0011). Synchronous: kept in the
 * command's transaction.
 */
#[ProjectionV2(self::NAME)]
#[FromAggregateStream(Lead::class)]
final readonly class LeadsProjection
{
    public const string NAME = 'crm_leads';
    public const string TABLE = 'crm_leads';

    public function __construct(private ConnectionFactory $connectionFactory) {}

    #[ProjectionInitialization]
    public function initialize(): void
    {
        foreach (self::schemaSql() as $statement) {
            $this->connection()->executeStatement($statement);
        }
    }

    #[ProjectionReset]
    public function reset(): void
    {
        $this->connection()->executeStatement('DELETE FROM ' . self::TABLE);
    }

    #[ProjectionDelete]
    public function delete(): void
    {
        $this->connection()->executeStatement('DROP TABLE IF EXISTS ' . self::TABLE);
    }

    #[EventHandler]
    public function whenCaptured(LeadCaptured $event): void
    {
        $prospect = $event->prospect;
        $this->connection()->insert(self::TABLE, [
            'lead_id' => (string) $event->leadId,
            'prospect_id' => (string) $event->prospectId,
            'kind' => $prospect->kind,
            'first_name' => $prospect->firstName,
            'last_name' => $prospect->lastName,
            'name' => $prospect->name,
            'status' => LeadStatus::Captured->value,
            'captured_at' => StoredValues::date($event->capturedAt),
        ]);
    }

    #[EventHandler]
    public function whenQualified(LeadQualified $event): void
    {
        $this->update((string) $event->leadId, ['status' => LeadStatus::Qualified->value]);
    }

    #[EventHandler]
    public function whenDisqualified(LeadDisqualified $event): void
    {
        $this->update((string) $event->leadId, ['status' => LeadStatus::Disqualified->value, 'disqualification_reason' => (string) $event->reason]);
    }

    #[EventHandler]
    public function whenConversionRequested(LeadConversionRequested $event): void
    {
        $this->update((string) $event->leadId, ['status' => LeadStatus::Converting->value, 'conversion_refusal' => null]);
    }

    #[EventHandler]
    public function whenConversionRefused(LeadConversionRefused $event): void
    {
        $this->update((string) $event->leadId, ['status' => LeadStatus::Qualified->value, 'conversion_refusal' => $event->reason]);
    }

    #[EventHandler]
    public function whenConverted(LeadConverted $event): void
    {
        $this->update((string) $event->leadId, [
            'status' => LeadStatus::Converted->value,
            'party_id' => (string) $event->party,
            'opportunity_id' => (string) $event->opportunityId,
            'converted_at' => StoredValues::date($event->convertedAt),
            ...($event->registered ? [] : self::NO_NAMES),
        ]);
    }

    #[EventHandler]
    public function whenPersonalDataErased(LeadPersonalDataErased $event): void
    {
        $this->update((string) $event->leadId, self::NO_NAMES);
    }

    /**
     * The table; idempotent. Also run by the module's migration: an erasure clears it before a lead may have been
     * projected.
     *
     * @return list<string>
     */
    public static function schemaSql(): array
    {
        return [
            'CREATE TABLE IF NOT EXISTS ' . self::TABLE . ' (
                lead_id UUID PRIMARY KEY,
                prospect_id UUID NOT NULL,
                kind TEXT NOT NULL,
                first_name TEXT,
                last_name TEXT,
                name TEXT,
                status TEXT NOT NULL,
                disqualification_reason TEXT,
                conversion_refusal TEXT,
                party_id UUID,
                opportunity_id UUID,
                captured_at TIMESTAMPTZ NOT NULL,
                converted_at TIMESTAMPTZ
            )',
            'CREATE INDEX IF NOT EXISTS ' . self::TABLE . '_prospect ON ' . self::TABLE . ' (prospect_id)',
            'CREATE INDEX IF NOT EXISTS ' . self::TABLE . '_status ON ' . self::TABLE . ' (status, captured_at)',
        ];
    }

    private const array NO_NAMES = ['first_name' => null, 'last_name' => null, 'name' => null];

    /** @param array<string, ?string> $values */
    private function update(string $lead, array $values): void
    {
        $this->connection()->update(self::TABLE, $values, ['lead_id' => $lead]);
    }

    private function connection(): Connection
    {
        return ReadModelConnection::of($this->connectionFactory);
    }
}
