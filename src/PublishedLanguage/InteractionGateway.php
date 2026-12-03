<?php

declare(strict_types=1);

namespace ArchIM\Crm\PublishedLanguage;

use ArchIM\Crm\PublishedLanguage\Command\AmendInteraction;
use ArchIM\Crm\PublishedLanguage\Command\RecordInteraction;
use ArchIM\Crm\PublishedLanguage\Command\RetractInteraction;
use Ecotone\Dbal\DbalTransaction\DbalTransaction;
use Ecotone\Messaging\Attribute\BusinessMethod;
use Ecotone\Messaging\Attribute\Parameter\Payload;

/**
 * Interactions with parties. Read the timelines from `ReadModel\CrmQueriesGateway`. A gateway call does not go through
 * the command bus, so `#[DbalTransaction]` makes the change and its outbox rows one transaction.
 */
#[DbalTransaction]
interface InteractionGateway
{
    final public const string RECORD = 'crm.interaction.record';
    final public const string AMEND = 'crm.interaction.amend';
    final public const string RETRACT = 'crm.interaction.retract';

    #[BusinessMethod(self::RECORD)]
    public function record(#[Payload] RecordInteraction $command): void;

    #[BusinessMethod(self::AMEND)]
    public function amend(#[Payload] AmendInteraction $command): void;

    #[BusinessMethod(self::RETRACT)]
    public function retract(#[Payload] RetractInteraction $command): void;
}
