<?php

declare(strict_types=1);

namespace ArchIM\Crm\Infrastructure\PersonalData;

use ArchIM\PersonalData\DbalPersonalDataKeys;
use Interop\Queue\ConnectionFactory;

/**
 * CRM's keys of personal data (ADR 0011), in its own database: the table of the shared mechanism. The runtime registers
 * `in()` as the service `SERVICE`, CRM's own, so that CRM next to Party in one kernel does not share Party's keys, and
 * its migration runs `schemaSql()`.
 */
final class CrmPersonalDataKeys
{
    public const string SERVICE = 'crm.personal_data_keys';

    public const string TABLE = 'crm_personal_data_keys';

    public static function in(ConnectionFactory $connectionFactory): DbalPersonalDataKeys
    {
        return new DbalPersonalDataKeys($connectionFactory, self::TABLE);
    }

    /** @return list<string> */
    public static function schemaSql(): array
    {
        return DbalPersonalDataKeys::schemaSql(self::TABLE);
    }
}
