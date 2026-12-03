<?php

declare(strict_types=1);

namespace ArchIM\Crm\Infrastructure\ReadModel;

use ArchIM\Crm\Event\InteractionAmended;
use ArchIM\Crm\Event\InteractionRecorded;
use ArchIM\Crm\Event\InteractionRetracted;
use ArchIM\Crm\Infrastructure\Converter\StoredValues;
use ArchIM\Crm\Interaction;
use ArchIM\Crm\Interaction\InteractionContent;
use ArchIM\Crm\Interaction\Participant;
use Doctrine\DBAL\Connection;
use Ecotone\EventSourcing\Attribute\FromAggregateStream;
use Ecotone\EventSourcing\Attribute\ProjectionDelete;
use Ecotone\EventSourcing\Attribute\ProjectionInitialization;
use Ecotone\EventSourcing\Attribute\ProjectionReset;
use Ecotone\Modelling\Attribute\EventHandler;
use Ecotone\Projecting\Attribute\ProjectionV2;
use Interop\Queue\ConnectionFactory;

/**
 * The timelines of parties, from the `crm_interaction` stream: one row per interaction with whom it is about, its kind,
 * moment and participants, and its subject and notes in plain text. Those are personal data of the party it is about:
 * `CrmParties` clears them when Party erases the person (ADR 0008, ADR 0011), as an interaction read from the stream
 * after the erasure carries them erased. Synchronous: kept in the command's transaction.
 */
#[ProjectionV2(self::NAME)]
#[FromAggregateStream(Interaction::class)]
final readonly class TimelineProjection
{
    public const string NAME = 'crm_timeline';
    public const string TABLE = 'crm_timeline';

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
    public function whenRecorded(InteractionRecorded $event): void
    {
        $this->connection()->insert(self::TABLE, ['interaction_id' => (string) $event->interactionId, 'about' => (string) $event->about, 'retracted' => 'false', ...self::content($event->content)]);
    }

    #[EventHandler]
    public function whenAmended(InteractionAmended $event): void
    {
        $this->connection()->update(self::TABLE, self::content($event->content), ['interaction_id' => (string) $event->interactionId]);
    }

    #[EventHandler]
    public function whenRetracted(InteractionRetracted $event): void
    {
        $this->connection()->update(self::TABLE, ['retracted' => 'true'], ['interaction_id' => (string) $event->interactionId]);
    }

    /**
     * The table and its indexes; idempotent. Also run by the module's migration: an erasure clears it before an
     * interaction may have been projected.
     *
     * @return list<string>
     */
    public static function schemaSql(): array
    {
        return [
            'CREATE TABLE IF NOT EXISTS ' . self::TABLE . ' (
                interaction_id UUID PRIMARY KEY,
                about UUID NOT NULL,
                kind TEXT NOT NULL,
                occurred_at TIMESTAMPTZ NOT NULL,
                participants JSONB NOT NULL,
                subject TEXT,
                notes TEXT,
                retracted BOOLEAN NOT NULL
            )',
            'CREATE INDEX IF NOT EXISTS ' . self::TABLE . '_about ON ' . self::TABLE . ' (about, occurred_at)',
            'CREATE INDEX IF NOT EXISTS ' . self::TABLE . '_participants ON ' . self::TABLE . ' USING GIN (participants jsonb_path_ops)',
        ];
    }

    /** @return array<string, ?string> */
    private static function content(InteractionContent $content): array
    {
        $erased = $content->erased;

        return [
            'kind' => (string) $content->kind,
            'occurred_at' => StoredValues::date($content->occurredAt),
            'participants' => json_encode(array_map(static fn(Participant $participant): array => ['party' => (string) $participant->party, 'role' => $participant->role->value], $content->participants), \JSON_THROW_ON_ERROR),
            'subject' => $erased ? null : $content->subject,
            'notes' => $erased ? null : $content->notes,
        ];
    }

    private function connection(): Connection
    {
        return ReadModelConnection::of($this->connectionFactory);
    }
}
