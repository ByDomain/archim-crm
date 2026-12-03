<?php

declare(strict_types=1);

namespace ArchIM\Crm\PublishedLanguage;

use ArchIM\Crm\PublishedLanguage\Command\GiveConsent;
use ArchIM\Crm\PublishedLanguage\Command\WithdrawConsent;
use Ecotone\Dbal\DbalTransaction\DbalTransaction;
use Ecotone\Messaging\Attribute\BusinessMethod;
use Ecotone\Messaging\Attribute\Parameter\Payload;

/**
 * Consents of persons. Ask whether communication is allowed with `ReadModel\CrmQueriesGateway`. `#[DbalTransaction]`
 * makes the change and its outbox rows one transaction.
 */
#[DbalTransaction]
interface ConsentGateway
{
    final public const string GIVE = 'crm.consent.give';
    final public const string WITHDRAW = 'crm.consent.withdraw';

    #[BusinessMethod(self::GIVE)]
    public function give(#[Payload] GiveConsent $command): void;

    #[BusinessMethod(self::WITHDRAW)]
    public function withdraw(#[Payload] WithdrawConsent $command): void;
}
