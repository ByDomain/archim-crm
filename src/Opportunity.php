<?php

declare(strict_types=1);

namespace ArchIM\Crm;

use ArchIM\Crm\Event\InteractionLinked;
use ArchIM\Crm\Event\OpportunityClientRoleAdded;
use ArchIM\Crm\Event\OpportunityClientRoleRefused;
use ArchIM\Crm\Event\OpportunityLost;
use ArchIM\Crm\Event\OpportunityMoved;
use ArchIM\Crm\Event\OpportunityOpened;
use ArchIM\Crm\Event\OpportunityPlanRevised;
use ArchIM\Crm\Event\OpportunityWon;
use ArchIM\Crm\Interaction\KnownInteractions;
use ArchIM\Crm\Opportunity\LossReason;
use ArchIM\Crm\Opportunity\OpportunityPlan;
use ArchIM\Crm\Opportunity\Pipeline;
use ArchIM\Crm\Opportunity\PipelineStage;
use ArchIM\Crm\Opportunity\StageName;
use ArchIM\Crm\Party\KnownParties;
use ArchIM\Crm\PublishedLanguage\Command\LinkInteraction;
use ArchIM\Crm\PublishedLanguage\Command\LoseOpportunity;
use ArchIM\Crm\PublishedLanguage\Command\MoveOpportunity;
use ArchIM\Crm\PublishedLanguage\Command\OpenOpportunity;
use ArchIM\Crm\PublishedLanguage\Command\ReviseOpportunityPlan;
use ArchIM\Crm\PublishedLanguage\Command\WinOpportunity;
use ArchIM\Crm\PublishedLanguage\Distributed\CrmReplies;
use ArchIM\Crm\PublishedLanguage\Exception\OpportunityNotAllowed;
use ArchIM\Crm\PublishedLanguage\OpportunityGateway;
use ArchIM\Crm\PublishedLanguage\OpportunityId;
use ArchIM\Crm\PublishedLanguage\PartyId;
use ArchIM\Messaging\Reply\ReplyTo;
use ArchIM\Quantity\Money\Money;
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
 * What we are working towards with a party: a process through the open stages of the pipeline, closed for good when
 * won or lost. Plan and execution are kept apart (the archetype): the plan (expected value, expected close, next step)
 * is revised with its history kept, so the forecast can be compared with the outcome; the execution is the interactions
 * with the party linked to it and the outcome. A stage carries the probability configured for it when entered, so a
 * forecast of the past is not changed by a later configuration. A won opportunity makes its party a client: Party is
 * asked to give it the role (ADR 0012) and its answer is kept.
 */
#[EventSourcingAggregate]
#[Stream(self::STREAM)]
#[AggregateType(self::AGGREGATE_TYPE)]
final class Opportunity
{
    use WithAggregateVersioning;

    public const string STREAM = 'crm_opportunity';
    public const string AGGREGATE_TYPE = 'crm_opportunity';

    #[Identifier]
    private OpportunityId $opportunityId;

    private PartyId $party;

    private StageName $stage;

    private OpportunityPlan $plan;

    /** @var array<string, true> */
    private array $interactions = [];

    private ?Money $wonFor = null;

    private ?LossReason $lostFor = null;

    private bool $clientRoleAdded = false;

    private ?string $clientRoleRefusedFor = null;

    /** @return list<object> */
    #[CommandHandler(OpportunityGateway::OPEN)]
    public static function open(#[Payload] OpenOpportunity $command, #[Reference] KnownParties $parties, #[Reference] Pipeline $pipeline): array
    {
        if (!$parties->isKnown($command->party)) {
            throw new OpportunityNotAllowed(\sprintf('Party %s is not known to CRM', $command->party));
        }

        return [new OpportunityOpened($command->opportunityId, $command->party, $command->title, self::stageOf($pipeline, $command->stage), $command->plan, $command->openedAt)];
    }

    /** @return list<object> */
    #[CommandHandler(OpportunityGateway::MOVE)]
    public function move(#[Payload] MoveOpportunity $command, #[Reference] Pipeline $pipeline): array
    {
        $this->assertOpen();
        if ($this->stage->equals($command->stage)) {
            return [];
        }

        return [new OpportunityMoved($this->opportunityId, $this->party, self::stageOf($pipeline, $command->stage), $command->movedAt)];
    }

    /** @return list<object> */
    #[CommandHandler(OpportunityGateway::REVISE_PLAN)]
    public function revisePlan(#[Payload] ReviseOpportunityPlan $command): array
    {
        $this->assertOpen();
        if ($this->plan->equals($command->plan)) {
            return [];
        }

        return [new OpportunityPlanRevised($this->opportunityId, $this->party, $command->plan, $command->revisedAt)];
    }

    /** @return list<object> */
    #[CommandHandler(OpportunityGateway::LINK_INTERACTION)]
    public function linkInteraction(#[Payload] LinkInteraction $command, #[Reference] KnownInteractions $interactions): array
    {
        if (isset($this->interactions[(string) $command->interactionId])) {
            return [];
        }
        $this->assertOpen();
        if (!$interactions->isAbout($command->interactionId, $this->party)) {
            throw new OpportunityNotAllowed(\sprintf('Interaction %s is not an interaction with party %s', $command->interactionId, $this->party));
        }

        return [new InteractionLinked($this->opportunityId, $this->party, $command->interactionId, $command->linkedAt)];
    }

    /** @return list<object> */
    #[CommandHandler(OpportunityGateway::WIN)]
    public function win(#[Payload] WinOpportunity $command): array
    {
        if ($this->wonFor !== null && $this->wonFor->currency() === $command->actualValue->currency() && $this->wonFor->value() === $command->actualValue->value()) {
            return [];
        }
        $this->assertOpen();
        if ($command->actualValue->isNegative()) {
            throw new OpportunityNotAllowed('An opportunity is not won for a negative value');
        }

        return [new OpportunityWon($this->opportunityId, $this->party, $command->actualValue, $command->wonAt)];
    }

    /** @return list<object> */
    #[CommandHandler(OpportunityGateway::LOSE)]
    public function lose(#[Payload] LoseOpportunity $command): array
    {
        if ($this->lostFor !== null && $this->lostFor->equals($command->reason)) {
            return [];
        }
        $this->assertOpen();

        return [new OpportunityLost($this->opportunityId, $this->party, $command->reason, $command->lostAt)];
    }

    /**
     * Party's answer to giving the party of the won opportunity the role of a client (`party.command_outcome`): kept
     * once; an answer after the role was added changes nothing.
     *
     * @param array{outcome: string, reason?: ?string} $outcome
     *
     * @return list<object>
     */
    #[Distributed]
    #[CommandHandler(CrmReplies::OPPORTUNITY_CLIENT_ROLE, endpointId: 'crm.opportunity.receive_client_role', identifierMetadataMapping: ['opportunityId' => ReplyTo::TARGET_HEADER_PREFIX . 'opportunityId'])]
    public function clientRole(array $outcome): array
    {
        if ($this->clientRoleAdded) {
            return [];
        }

        return match ($outcome['outcome']) {
            'role_added' => [new OpportunityClientRoleAdded($this->opportunityId, $this->party)],
            'refused' => $this->clientRoleRefusedFor === ($outcome['reason'] ?? '') ? [] : [new OpportunityClientRoleRefused($this->opportunityId, $this->party, (string) ($outcome['reason'] ?? ''))],
            default => throw new \UnexpectedValueException(\sprintf('Not an answer to adding a role: %s', $outcome['outcome'])),
        };
    }

    #[EventSourcingHandler]
    public function applyOpened(OpportunityOpened $event): void
    {
        $this->opportunityId = $event->opportunityId;
        $this->party = $event->party;
        $this->stage = $event->stage->name;
        $this->plan = $event->plan;
    }

    #[EventSourcingHandler]
    public function applyMoved(OpportunityMoved $event): void
    {
        $this->stage = $event->stage->name;
    }

    #[EventSourcingHandler]
    public function applyPlanRevised(OpportunityPlanRevised $event): void
    {
        $this->plan = $event->plan;
    }

    #[EventSourcingHandler]
    public function applyInteractionLinked(InteractionLinked $event): void
    {
        $this->interactions[(string) $event->interactionId] = true;
    }

    #[EventSourcingHandler]
    public function applyWon(OpportunityWon $event): void
    {
        $this->wonFor = $event->actualValue;
    }

    #[EventSourcingHandler]
    public function applyLost(OpportunityLost $event): void
    {
        $this->lostFor = $event->reason;
    }

    #[EventSourcingHandler]
    public function applyClientRoleAdded(OpportunityClientRoleAdded $event): void
    {
        $this->clientRoleAdded = true;
    }

    #[EventSourcingHandler]
    public function applyClientRoleRefused(OpportunityClientRoleRefused $event): void
    {
        $this->clientRoleRefusedFor = $event->reason;
    }

    private function assertOpen(): void
    {
        if ($this->wonFor !== null || $this->lostFor !== null) {
            throw new OpportunityNotAllowed(\sprintf('Opportunity %s is closed', $this->opportunityId));
        }
    }

    private static function stageOf(Pipeline $pipeline, StageName $name): PipelineStage
    {
        return $pipeline->stage($name) ?? throw new OpportunityNotAllowed(\sprintf('Stage %s is not in the pipeline', $name));
    }
}
