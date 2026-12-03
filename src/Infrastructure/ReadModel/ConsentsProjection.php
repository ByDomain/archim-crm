<?php

declare(strict_types=1);

namespace ArchIM\Crm\Infrastructure\ReadModel;

use ArchIM\Crm\Consent;
use ArchIM\Crm\Event\ConsentGiven;
use ArchIM\Crm\Event\ConsentWithdrawn;
use ArchIM\Crm\Infrastructure\Converter\StoredValues;
use Doctrine\DBAL\Connection;
use Ecotone\EventSourcing\Attribute\FromAggregateStream;
use Ecotone\EventSourcing\Attribute\ProjectionDelete;
use Ecotone\EventSourcing\Attribute\ProjectionInitialization;
use Ecotone\EventSourcing\Attribute\ProjectionReset;
use Ecotone\Modelling\Attribute\EventHandler;
use Ecotone\Projecting\Attribute\ProjectionV2;
use Interop\Queue\ConnectionFactory;

/**
 * The grants of consents, from the `crm_consent` stream: one row per time a consent was given, with its terms and the
 * moment it stopped being in force (`ends_at`, excluded) and why (`ended_by`): given again with other terms (from their
 * `valid_from`, `replaced`) or withdrawn (`withdrawn`). In force from `valid_from`, included, until the earlier of
 * `valid_until` and `ends_at`, both excluded. Whether communication was allowed at any moment is answered from it. The
 * detail of the source is personal data: `CrmParties` clears it when Party erases the person (ADR 0011), as a grant
 * read from the stream after the erasure carries it erased. Synchronous: kept in the command's transaction.
 */
#[ProjectionV2(self::NAME)]
#[FromAggregateStream(Consent::class)]
final readonly class ConsentsProjection
{
    public const string NAME = 'crm_consents';
    public const string TABLE = 'crm_consent_grants';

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
    public function whenGiven(ConsentGiven $event): void
    {
        $terms = $event->terms;
        $this->endFrom((string) $event->consentId, $terms->validFrom, 'replaced');
        $this->connection()->insert(self::TABLE, [
            'consent_id' => (string) $event->consentId,
            'party_id' => (string) $event->person,
            'purpose' => (string) $event->purpose,
            'channel' => (string) $event->channel,
            'legal_basis' => $terms->legalBasis->value,
            'valid_from' => StoredValues::date($terms->validFrom),
            'valid_until' => $terms->validUntil === null ? null : StoredValues::date($terms->validUntil),
            'source_kind' => (string) $terms->source->kind,
            'source_detail' => $terms->source->erased ? null : $terms->source->detail,
            'given_at' => StoredValues::date($event->givenAt),
        ]);
    }

    #[EventHandler]
    public function whenWithdrawn(ConsentWithdrawn $event): void
    {
        $this->endFrom((string) $event->consentId, $event->withdrawnAt, 'withdrawn');
    }

    /**
     * The table and its indexes; idempotent. Also run by the module's migration: an erasure clears it before a consent
     * may have been projected.
     *
     * @return list<string>
     */
    public static function schemaSql(): array
    {
        return [
            'CREATE TABLE IF NOT EXISTS ' . self::TABLE . ' (
                grant_id BIGSERIAL PRIMARY KEY,
                consent_id UUID NOT NULL,
                party_id UUID NOT NULL,
                purpose TEXT NOT NULL,
                channel TEXT NOT NULL,
                legal_basis TEXT NOT NULL,
                valid_from TIMESTAMPTZ NOT NULL,
                valid_until TIMESTAMPTZ,
                ends_at TIMESTAMPTZ,
                ended_by TEXT,
                source_kind TEXT NOT NULL,
                source_detail TEXT,
                given_at TIMESTAMPTZ NOT NULL
            )',
            'CREATE INDEX IF NOT EXISTS ' . self::TABLE . '_consent ON ' . self::TABLE . ' (consent_id)',
            'CREATE INDEX IF NOT EXISTS ' . self::TABLE . '_party ON ' . self::TABLE . ' (party_id, purpose, channel)',
        ];
    }

    /**
     * Earlier grants of the consent stop being in force at `from`. Terms given again end only the grant not ended yet:
     * the aggregate never lets them start before an earlier end, so they never move one. A withdrawal ends every grant
     * still in force after it, also one already ended later by terms not in force yet, so that nothing applies after
     * the withdrawal; it only ever moves an end earlier.
     */
    private function endFrom(string $consent, \DateTimeImmutable $from, string $by): void
    {
        $this->connection()->executeStatement(
            'UPDATE ' . self::TABLE . ' SET ends_at = CAST(:from AS timestamptz), ended_by = :by WHERE consent_id = :consent AND '
                . ($by === 'withdrawn' ? '(ends_at IS NULL OR ends_at > CAST(:from AS timestamptz))' : 'ends_at IS NULL'),
            ['consent' => $consent, 'from' => StoredValues::date($from), 'by' => $by],
        );
    }

    private function connection(): Connection
    {
        return ReadModelConnection::of($this->connectionFactory);
    }
}
