<?php

declare(strict_types=1);

namespace ArchIM\Crm\PublishedLanguage;

use ArchIM\Crm\PublishedLanguage\Command\LinkInteraction;
use ArchIM\Crm\PublishedLanguage\Command\LoseOpportunity;
use ArchIM\Crm\PublishedLanguage\Command\MoveOpportunity;
use ArchIM\Crm\PublishedLanguage\Command\OpenOpportunity;
use ArchIM\Crm\PublishedLanguage\Command\ReviseOpportunityPlan;
use ArchIM\Crm\PublishedLanguage\Command\WinOpportunity;
use Ecotone\Dbal\DbalTransaction\DbalTransaction;
use Ecotone\Messaging\Attribute\BusinessMethod;
use Ecotone\Messaging\Attribute\Parameter\Payload;

/**
 * Opportunities: the pipeline of what we are working towards with parties. Read the pipeline and the forecast from
 * `ReadModel\CrmQueriesGateway`. `#[DbalTransaction]` makes the change and its outbox rows one transaction.
 */
#[DbalTransaction]
interface OpportunityGateway
{
    final public const string OPEN = 'crm.opportunity.open';
    final public const string MOVE = 'crm.opportunity.move';
    final public const string REVISE_PLAN = 'crm.opportunity.revise_plan';
    final public const string LINK_INTERACTION = 'crm.opportunity.link_interaction';
    final public const string WIN = 'crm.opportunity.win';
    final public const string LOSE = 'crm.opportunity.lose';

    #[BusinessMethod(self::OPEN)]
    public function open(#[Payload] OpenOpportunity $command): void;

    #[BusinessMethod(self::MOVE)]
    public function move(#[Payload] MoveOpportunity $command): void;

    #[BusinessMethod(self::REVISE_PLAN)]
    public function revisePlan(#[Payload] ReviseOpportunityPlan $command): void;

    #[BusinessMethod(self::LINK_INTERACTION)]
    public function linkInteraction(#[Payload] LinkInteraction $command): void;

    #[BusinessMethod(self::WIN)]
    public function win(#[Payload] WinOpportunity $command): void;

    #[BusinessMethod(self::LOSE)]
    public function lose(#[Payload] LoseOpportunity $command): void;
}
