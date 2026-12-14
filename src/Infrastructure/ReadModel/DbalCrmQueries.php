<?php

declare(strict_types=1);

namespace ArchIM\Crm\Infrastructure\ReadModel;

use ArchIM\Crm\CalendarDate;
use ArchIM\Crm\Infrastructure\Converter\StoredValues;
use ArchIM\Crm\Lead\LeadStatus;
use ArchIM\Crm\PublishedLanguage\ConsentId;
use ArchIM\Crm\PublishedLanguage\InteractionId;
use ArchIM\Crm\PublishedLanguage\LeadId;
use ArchIM\Crm\PublishedLanguage\OpportunityId;
use ArchIM\Crm\PublishedLanguage\PartyId;
use ArchIM\Crm\ReadModel\ConsentGrant;
use ArchIM\Crm\ReadModel\CrmQueriesGateway;
use ArchIM\Crm\ReadModel\FindLeads;
use ArchIM\Crm\ReadModel\FindPipeline;
use ArchIM\Crm\ReadModel\FindTimeline;
use ArchIM\Crm\ReadModel\Forecast;
use ArchIM\Crm\ReadModel\ForecastAccuracy;
use ArchIM\Crm\ReadModel\ForecastLine;
use ArchIM\Crm\ReadModel\InteractionRecord;
use ArchIM\Crm\ReadModel\LeadRecord;
use ArchIM\Crm\ReadModel\MayCommunicate;
use ArchIM\Crm\ReadModel\OpportunityRecord;
use ArchIM\Crm\ReadModel\TimelineEntry;
use Doctrine\DBAL\Connection;
use Ecotone\Modelling\Attribute\QueryHandler;
use Interop\Queue\ConnectionFactory;

/** CRM's queries over its read models. */
final readonly class DbalCrmQueries
{
    private const string INTERACTIONS = 'SELECT interaction_id, about, kind, occurred_at, participants, subject, notes, retracted FROM ' . TimelineProjection::TABLE;
    private const string LEADS = 'SELECT lead_id, kind, first_name, last_name, name, status, disqualification_reason, conversion_refusal, party_id, opportunity_id, captured_at, converted_at FROM ' . LeadsProjection::TABLE;
    private const string OPPORTUNITIES = 'SELECT opportunity_id, party_id, title, stage, probability, expected_amount, expected_currency, expected_close_on, next_step, next_step_due_on, status, actual_amount, actual_currency, loss_reason, client_role, client_role_refusal FROM ' . OpportunitiesProjection::TABLE;
    private const string GRANTS = 'SELECT consent_id, purpose, channel, legal_basis, valid_from, valid_until, ends_at, ended_by, source_kind, source_detail, given_at FROM ' . ConsentsProjection::TABLE;

    public function __construct(private ConnectionFactory $connectionFactory) {}

    /** @return list<TimelineEntry> */
    #[QueryHandler(CrmQueriesGateway::TIMELINE)]
    public function timeline(FindTimeline $query): array
    {
        $rows = $this->connection()->fetchAllAssociative(
            self::INTERACTIONS . '
             WHERE NOT retracted
               AND (about = :party OR participants @> jsonb_build_array(jsonb_build_object(\'party\', CAST(:party AS text))))
               AND (CAST(:before AS timestamptz) IS NULL OR occurred_at < CAST(:before AS timestamptz))
             ORDER BY occurred_at DESC, interaction_id
             LIMIT ' . $query->limit,
            ['party' => (string) $query->party, 'before' => $query->before === null ? null : StoredValues::date($query->before)],
        );

        return array_map(self::timelineEntry(...), $rows);
    }

    #[QueryHandler(CrmQueriesGateway::INTERACTION)]
    public function interaction(InteractionId $interaction): ?InteractionRecord
    {
        $row = $this->connection()->fetchAssociative(self::INTERACTIONS . ' WHERE interaction_id = :interaction', ['interaction' => (string) $interaction]);

        return $row === false ? null : new InteractionRecord(self::timelineEntry($row), (bool) $row['retracted']);
    }

    #[QueryHandler(CrmQueriesGateway::CONSENT_IN_FORCE)]
    public function consentInForce(MayCommunicate $query): ?ConsentGrant
    {
        $row = $this->connection()->fetchAssociative(
            self::GRANTS . ' WHERE party_id = :party AND purpose = :purpose AND channel = :channel
               AND valid_from <= CAST(:at AS timestamptz)
               AND (valid_until IS NULL OR valid_until > CAST(:at AS timestamptz))
               AND (ends_at IS NULL OR ends_at > CAST(:at AS timestamptz))
             ORDER BY grant_id DESC LIMIT 1',
            ['party' => (string) $query->person, 'purpose' => (string) $query->purpose, 'channel' => (string) $query->channel, 'at' => StoredValues::date($query->at)],
        );

        return $row === false ? null : self::grant($row);
    }

    /** @return list<ConsentGrant> */
    #[QueryHandler(CrmQueriesGateway::CONSENTS)]
    public function consentsOf(PartyId $person): array
    {
        return array_map(self::grant(...), $this->connection()->fetchAllAssociative(self::GRANTS . ' WHERE party_id = :party ORDER BY purpose, channel, grant_id', ['party' => (string) $person]));
    }

    #[QueryHandler(CrmQueriesGateway::OPPORTUNITY)]
    public function opportunity(OpportunityId $opportunity): ?OpportunityRecord
    {
        $row = $this->connection()->fetchAssociative(self::OPPORTUNITIES . ' WHERE opportunity_id = :opportunity', ['opportunity' => (string) $opportunity]);

        return $row === false ? null : $this->opportunityOf($row);
    }

    #[QueryHandler(CrmQueriesGateway::LEAD)]
    public function lead(LeadId $lead): ?LeadRecord
    {
        $row = $this->connection()->fetchAssociative(self::LEADS . ' WHERE lead_id = :lead', ['lead' => (string) $lead]);

        return $row === false ? null : self::leadOf($row);
    }

    /** @return list<LeadRecord> */
    #[QueryHandler(CrmQueriesGateway::LEADS)]
    public function leads(FindLeads $query): array
    {
        $rows = $this->connection()->fetchAllAssociative(
            self::LEADS . ' WHERE (CAST(:status AS text) IS NULL OR status = CAST(:status AS text)) ORDER BY captured_at, lead_id',
            ['status' => $query->status?->value],
        );

        return array_map(self::leadOf(...), $rows);
    }

    /** @return list<OpportunityRecord> */
    #[QueryHandler(CrmQueriesGateway::PIPELINE)]
    public function pipeline(FindPipeline $query): array
    {
        $rows = $this->connection()->fetchAllAssociative(
            self::OPPORTUNITIES . " WHERE status = 'open' AND (CAST(:party AS uuid) IS NULL OR party_id = CAST(:party AS uuid)) ORDER BY expected_close_on, opportunity_id",
            ['party' => $query->party === null ? null : (string) $query->party],
        );

        return array_map($this->opportunityOf(...), $rows);
    }

    /** @return list<ForecastLine> */
    #[QueryHandler(CrmQueriesGateway::FORECAST)]
    public function forecast(Forecast $query): array
    {
        $rows = $this->connection()->fetchAllAssociative(
            'SELECT expected_currency, count(*) AS opportunities, sum(expected_amount) AS expected, sum(expected_amount * probability / 100.0) AS weighted
             FROM ' . OpportunitiesProjection::TABLE . "
             WHERE status = 'open' AND expected_close_on BETWEEN CAST(:from AS date) AND CAST(:until AS date)
             GROUP BY expected_currency ORDER BY expected_currency",
            ['from' => $query->from->format(CalendarDate::FORMAT), 'until' => $query->until->format(CalendarDate::FORMAT)],
        );

        return array_map(static fn(array $row): ForecastLine => new ForecastLine($row['expected_currency'], (int) $row['opportunities'], self::decimal($row['expected']), self::decimal($row['weighted'])), $rows);
    }

    /** @return list<ForecastAccuracy> */
    #[QueryHandler(CrmQueriesGateway::FORECAST_ACCURACY)]
    public function forecastAccuracy(Forecast $query): array
    {
        $rows = $this->connection()->fetchAllAssociative(
            'SELECT o.opportunity_id, o.status, o.actual_amount, o.closed_at, first.expected_currency, first.expected_amount AS first_amount, first.expected_close_on AS first_close_on,
                    last.expected_amount AS last_amount, last.expected_close_on AS last_close_on, (SELECT count(*) FROM ' . OpportunitiesProjection::PLANS . ' p WHERE p.opportunity_id = o.opportunity_id) AS revisions
             FROM ' . OpportunitiesProjection::TABLE . ' o
             JOIN LATERAL (SELECT * FROM ' . OpportunitiesProjection::PLANS . ' p WHERE p.opportunity_id = o.opportunity_id ORDER BY revision LIMIT 1) first ON true
             JOIN LATERAL (SELECT * FROM ' . OpportunitiesProjection::PLANS . " p WHERE p.opportunity_id = o.opportunity_id ORDER BY revision DESC LIMIT 1) last ON true
             WHERE o.status <> 'open' AND CAST(o.closed_at AS date) BETWEEN CAST(:from AS date) AND CAST(:until AS date)
             ORDER BY o.closed_at, o.opportunity_id",
            ['from' => $query->from->format(CalendarDate::FORMAT), 'until' => $query->until->format(CalendarDate::FORMAT)],
        );

        return array_map(static fn(array $row): ForecastAccuracy => new ForecastAccuracy(
            OpportunityId::ofString($row['opportunity_id']),
            $row['expected_currency'],
            self::decimal($row['first_amount']),
            $row['first_close_on'],
            self::decimal($row['last_amount']),
            $row['last_close_on'],
            (int) $row['revisions'],
            $row['status'],
            $row['actual_amount'] === null ? null : self::decimal($row['actual_amount']),
            self::utc($row['closed_at']),
        ), $rows);
    }

    /** @param array<string, mixed> $row */
    private static function leadOf(array $row): LeadRecord
    {
        return new LeadRecord(
            LeadId::ofString($row['lead_id']),
            $row['kind'],
            $row['first_name'],
            $row['last_name'],
            $row['name'],
            LeadStatus::from($row['status']),
            $row['disqualification_reason'],
            $row['conversion_refusal'],
            $row['party_id'] === null ? null : PartyId::ofString($row['party_id']),
            $row['opportunity_id'] === null ? null : OpportunityId::ofString($row['opportunity_id']),
            self::utc($row['captured_at']),
            $row['converted_at'] === null ? null : self::utc($row['converted_at']),
        );
    }

    /** @param array<string, mixed> $row */
    private function opportunityOf(array $row): OpportunityRecord
    {
        return new OpportunityRecord(
            OpportunityId::ofString($row['opportunity_id']),
            PartyId::ofString($row['party_id']),
            $row['title'],
            $row['stage'],
            (int) $row['probability'],
            self::decimal($row['expected_amount']),
            $row['expected_currency'],
            $row['expected_close_on'],
            $row['next_step'],
            $row['next_step_due_on'],
            $row['status'],
            $row['actual_amount'] === null ? null : self::decimal($row['actual_amount']),
            $row['actual_currency'],
            $row['loss_reason'],
            $this->connection()->fetchFirstColumn('SELECT l.interaction_id FROM ' . OpportunitiesProjection::INTERACTIONS . ' l JOIN ' . TimelineProjection::TABLE . ' t ON t.interaction_id = l.interaction_id
             WHERE l.opportunity_id = :opportunity AND NOT t.retracted ORDER BY l.linked_at, l.interaction_id', ['opportunity' => $row['opportunity_id']]),
            $row['client_role'],
            $row['client_role_refusal'],
        );
    }

    /** A decimal from PostgreSQL without trailing zeros, as `Money::value()` gives it. */
    private static function decimal(string $value): string
    {
        if (!str_contains($value, '.')) {
            return $value;
        }
        $stripped = rtrim(rtrim($value, '0'), '.');

        return $stripped === '' || $stripped === '-' ? '0' : $stripped;
    }

    /** @param array<string, mixed> $row */
    private static function grant(array $row): ConsentGrant
    {
        return new ConsentGrant(
            ConsentId::ofString($row['consent_id']),
            $row['purpose'],
            $row['channel'],
            $row['legal_basis'],
            self::utc($row['valid_from']),
            $row['valid_until'] === null ? null : self::utc($row['valid_until']),
            $row['ends_at'] === null ? null : self::utc($row['ends_at']),
            $row['ended_by'],
            $row['source_kind'],
            $row['source_detail'],
            self::utc($row['given_at']),
        );
    }

    private static function utc(string $moment): \DateTimeImmutable
    {
        return new \DateTimeImmutable($moment)->setTimezone(new \DateTimeZone('UTC'));
    }

    /** @param array<string, mixed> $row */
    private static function timelineEntry(array $row): TimelineEntry
    {
        return new TimelineEntry(
            InteractionId::ofString($row['interaction_id']),
            PartyId::ofString($row['about']),
            $row['kind'],
            new \DateTimeImmutable($row['occurred_at'])->setTimezone(new \DateTimeZone('UTC')),
            json_decode($row['participants'], true, flags: \JSON_THROW_ON_ERROR),
            $row['subject'],
            $row['notes'],
        );
    }

    private function connection(): Connection
    {
        return ReadModelConnection::of($this->connectionFactory);
    }
}
