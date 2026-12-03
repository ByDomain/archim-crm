<?php

declare(strict_types=1);

namespace ArchIM\Crm\PublishedLanguage;

use ArchIM\Crm\PublishedLanguage\Command\CaptureLead;
use ArchIM\Crm\PublishedLanguage\Command\ConvertLead;
use ArchIM\Crm\PublishedLanguage\Command\ConvertLeadToKnownParty;
use ArchIM\Crm\PublishedLanguage\Command\DisqualifyLead;
use ArchIM\Crm\PublishedLanguage\Command\EraseLeadPersonalData;
use ArchIM\Crm\PublishedLanguage\Command\QualifyLead;
use Ecotone\Dbal\DbalTransaction\DbalTransaction;
use Ecotone\Messaging\Attribute\BusinessMethod;
use Ecotone\Messaging\Attribute\Parameter\Payload;

/**
 * Commands of leads. A refused one throws `Exception\LeadNotAllowed`. A conversion through Party ends when Party
 * answers (ADR 0012); `ReadModel\CrmQueriesGateway::lead` says where the lead is. `#[DbalTransaction]` makes the
 * change and its outbox rows one transaction.
 */
#[DbalTransaction]
interface LeadGateway
{
    final public const string CAPTURE = 'crm.lead.capture';
    final public const string QUALIFY = 'crm.lead.qualify';
    final public const string DISQUALIFY = 'crm.lead.disqualify';
    final public const string CONVERT = 'crm.lead.convert';
    final public const string CONVERT_TO_KNOWN_PARTY = 'crm.lead.convert_to_known_party';
    final public const string ERASE_PERSONAL_DATA = 'crm.lead.erase_personal_data';

    #[BusinessMethod(self::CAPTURE)]
    public function capture(#[Payload] CaptureLead $command): void;

    #[BusinessMethod(self::QUALIFY)]
    public function qualify(#[Payload] QualifyLead $command): void;

    #[BusinessMethod(self::DISQUALIFY)]
    public function disqualify(#[Payload] DisqualifyLead $command): void;

    #[BusinessMethod(self::CONVERT)]
    public function convert(#[Payload] ConvertLead $command): void;

    #[BusinessMethod(self::CONVERT_TO_KNOWN_PARTY)]
    public function convertToKnownParty(#[Payload] ConvertLeadToKnownParty $command): void;

    #[BusinessMethod(self::ERASE_PERSONAL_DATA)]
    public function erasePersonalData(#[Payload] EraseLeadPersonalData $command): void;
}
