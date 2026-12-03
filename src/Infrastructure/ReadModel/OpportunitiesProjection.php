<?php

declare(strict_types=1);

namespace ArchIM\Crm\Infrastructure\ReadModel;

use ArchIM\Crm\CalendarDate;
use ArchIM\Crm\Event\InteractionLinked;
use ArchIM\Crm\Event\OpportunityClientRoleAdded;
use ArchIM\Crm\Event\OpportunityClientRoleRefused;
use ArchIM\Crm\Event\OpportunityLost;
use ArchIM\Crm\Event\OpportunityMoved;
use ArchIM\Crm\Event\OpportunityOpened;
use ArchIM\Crm\Event\OpportunityPlanRevised;
use ArchIM\Crm\Event\OpportunityWon;
use ArchIM\Crm\Infrastructure\Converter\StoredValues;
use ArchIM\Crm\Opportunity;
use ArchIM\Crm\Opportunity\OpportunityPlan;
use Doctrine\DBAL\Connection;
use Ecotone\EventSourcing\Attribute\FromAggregateStream;
use Ecotone\EventSourcing\Attribute\ProjectionDelete;
use Ecotone\EventSourcing\Attribute\ProjectionInitialization;
use Ecotone\EventSourcing\Attribute\ProjectionReset;
use Ecotone\Modelling\Attribute\EventHandler;
use Ecotone\Projecting\Attribute\ProjectionV2;
use Interop\Queue\ConnectionFactory;

/**
 * Opportunities from the `crm_opportunity` stream: one row each with its stage, current plan and outcome
 * (`crm_opportunities`), every plan it had (`crm_opportunity_plans`, the forecast as it was) and the interactions that
 * carried it out (`crm_opportunity_interactions`). The title and the next step are free text about the party:
 * `CrmParties` clears them when Party erases the person (ADR 0011). Synchronous: kept in the command's transaction.
 */
#[ProjectionV2(self::NAME)]
#[FromAggregateStream(Opportunity::class)]
final readonly class OpportunitiesProjection
{
    public const string NAME = 'crm_opportunities';
    public const string TABLE = 'crm_opportunities';
    public const string PLANS = 'crm_opportunity_plans';
    public const string INTERACTIONS = 'crm_opportunity_interactions';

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
        foreach ([self::INTERACTIONS, self::PLANS, self::TABLE] as $table) {
            $this->connection()->executeStatement('DELETE FROM ' . $table);
        }
    }

    #[ProjectionDelete]
    public function delete(): void
    {
        foreach ([self::INTERACTIONS, self::PLANS, self::TABLE] as $table) {
            $this->connection()->executeStatement('DROP TABLE IF EXISTS ' . $table);
        }
    }

    #[EventHandler]
    public function whenOpened(OpportunityOpened $event): void
    {
        $this->connection()->insert(self::TABLE, [
            'opportunity_id' => (string) $event->opportunityId,
            'party_id' => (string) $event->party,
            'title' => $event->title->erased ? null : $event->title->title,
            'stage' => (string) $event->stage->name,
            'probability' => $event->stage->probability,
            ...self::plan($event->plan),
            'status' => 'open',
            'opened_at' => StoredValues::date($event->openedAt),
        ]);
        $this->recordPlan((string) $event->opportunityId, $event->plan, $event->openedAt);
    }

    #[EventHandler]
    public function whenMoved(OpportunityMoved $event): void
    {
        $this->connection()->update(self::TABLE, ['stage' => (string) $event->stage->name, 'probability' => $event->stage->probability], ['opportunity_id' => (string) $event->opportunityId]);
    }

    #[EventHandler]
    public function whenPlanRevised(OpportunityPlanRevised $event): void
    {
        $this->connection()->update(self::TABLE, self::plan($event->plan), ['opportunity_id' => (string) $event->opportunityId]);
        $this->recordPlan((string) $event->opportunityId, $event->plan, $event->revisedAt);
    }

    #[EventHandler]
    public function whenInteractionLinked(InteractionLinked $event): void
    {
        $this->connection()->insert(self::INTERACTIONS, ['opportunity_id' => (string) $event->opportunityId, 'interaction_id' => (string) $event->interactionId, 'linked_at' => StoredValues::date($event->linkedAt)]);
    }

    #[EventHandler]
    public function whenWon(OpportunityWon $event): void
    {
        $this->connection()->update(self::TABLE, ['status' => 'won', 'actual_amount' => $event->actualValue->value(), 'actual_currency' => $event->actualValue->currency(), 'closed_at' => StoredValues::date($event->wonAt)], ['opportunity_id' => (string) $event->opportunityId]);
    }

    #[EventHandler]
    public function whenLost(OpportunityLost $event): void
    {
        $this->connection()->update(self::TABLE, ['status' => 'lost', 'loss_reason' => (string) $event->reason, 'closed_at' => StoredValues::date($event->lostAt)], ['opportunity_id' => (string) $event->opportunityId]);
    }

    #[EventHandler]
    public function whenClientRoleAdded(OpportunityClientRoleAdded $event): void
    {
        $this->connection()->update(self::TABLE, ['client_role' => 'added', 'client_role_refusal' => null], ['opportunity_id' => (string) $event->opportunityId]);
    }

    #[EventHandler]
    public function whenClientRoleRefused(OpportunityClientRoleRefused $event): void
    {
        $this->connection()->update(self::TABLE, ['client_role' => 'refused', 'client_role_refusal' => $event->reason], ['opportunity_id' => (string) $event->opportunityId]);
    }

    /**
     * The tables and indexes; idempotent. Also run by the module's migration: an erasure clears them before an
     * opportunity may have been projected.
     *
     * @return list<string>
     */
    public static function schemaSql(): array
    {
        return [
            'CREATE TABLE IF NOT EXISTS ' . self::TABLE . ' (
                opportunity_id UUID PRIMARY KEY,
                party_id UUID NOT NULL,
                title TEXT,
                stage TEXT NOT NULL,
                probability INTEGER NOT NULL,
                expected_amount NUMERIC NOT NULL,
                expected_currency TEXT NOT NULL,
                expected_close_on DATE NOT NULL,
                next_step TEXT,
                next_step_due_on DATE,
                status TEXT NOT NULL,
                actual_amount NUMERIC,
                actual_currency TEXT,
                loss_reason TEXT,
                opened_at TIMESTAMPTZ NOT NULL,
                closed_at TIMESTAMPTZ
            )',
            'ALTER TABLE ' . self::TABLE . ' ADD COLUMN IF NOT EXISTS client_role TEXT',
            'ALTER TABLE ' . self::TABLE . ' ADD COLUMN IF NOT EXISTS client_role_refusal TEXT',
            'CREATE INDEX IF NOT EXISTS ' . self::TABLE . '_party ON ' . self::TABLE . ' (party_id)',
            'CREATE INDEX IF NOT EXISTS ' . self::TABLE . '_open ON ' . self::TABLE . ' (status, expected_close_on)',
            'CREATE TABLE IF NOT EXISTS ' . self::PLANS . ' (
                revision BIGSERIAL PRIMARY KEY,
                opportunity_id UUID NOT NULL,
                expected_amount NUMERIC NOT NULL,
                expected_currency TEXT NOT NULL,
                expected_close_on DATE NOT NULL,
                planned_at TIMESTAMPTZ NOT NULL
            )',
            'CREATE INDEX IF NOT EXISTS ' . self::PLANS . '_opportunity ON ' . self::PLANS . ' (opportunity_id, revision)',
            'CREATE TABLE IF NOT EXISTS ' . self::INTERACTIONS . ' (
                opportunity_id UUID NOT NULL,
                interaction_id UUID NOT NULL,
                linked_at TIMESTAMPTZ NOT NULL,
                PRIMARY KEY (opportunity_id, interaction_id)
            )',
        ];
    }

    /** @return array<string, ?string> */
    private static function plan(OpportunityPlan $plan): array
    {
        $step = $plan->nextStep;

        return [
            'expected_amount' => $plan->expectedValue->value(),
            'expected_currency' => $plan->expectedValue->currency(),
            'expected_close_on' => $plan->expectedCloseOn->format(CalendarDate::FORMAT),
            'next_step' => $step === null || $step->erased ? null : $step->description,
            'next_step_due_on' => $step?->dueOn->format(CalendarDate::FORMAT),
        ];
    }

    private function recordPlan(string $opportunity, OpportunityPlan $plan, \DateTimeImmutable $at): void
    {
        $this->connection()->insert(self::PLANS, [
            'opportunity_id' => $opportunity,
            'expected_amount' => $plan->expectedValue->value(),
            'expected_currency' => $plan->expectedValue->currency(),
            'expected_close_on' => $plan->expectedCloseOn->format(CalendarDate::FORMAT),
            'planned_at' => StoredValues::date($at),
        ]);
    }

    private function connection(): Connection
    {
        return ReadModelConnection::of($this->connectionFactory);
    }
}
