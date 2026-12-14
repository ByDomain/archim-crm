<?php

declare(strict_types=1);

namespace ArchIM\Crm\Infrastructure\Party;

use ArchIM\Crm\Infrastructure\Config\CrmConfig;
use ArchIM\Crm\Infrastructure\PersonalData\CrmPersonalDataKeys;
use ArchIM\Crm\Infrastructure\ReadModel\ConsentsProjection;
use ArchIM\Crm\Infrastructure\ReadModel\LeadsProjection;
use ArchIM\Crm\Infrastructure\ReadModel\OpportunitiesProjection;
use ArchIM\Crm\Infrastructure\ReadModel\ReadModelConnection;
use ArchIM\Crm\Infrastructure\ReadModel\TimelineProjection;
use ArchIM\Crm\Party\KnownParties;
use ArchIM\Crm\PublishedLanguage\PartyId;
use ArchIM\Messaging\MessageHeaders;
use ArchIM\PersonalData\PersonalDataKeys;
use Doctrine\DBAL\Connection;
use Ecotone\Messaging\Attribute\Asynchronous;
use Ecotone\Messaging\Attribute\Deduplicated;
use Ecotone\Messaging\Attribute\Parameter\Reference;
use Ecotone\Modelling\Attribute\Distributed;
use Ecotone\Modelling\Attribute\EventHandler;
use Interop\Queue\ConnectionFactory;

/**
 * CRM's own record of the parties Party registered (an anti-corruption layer: the id, the kind, the version), fed by
 * Party's public events on `crm.party_events` (Distributed Bus, deduplicated by public id); interactions are recorded
 * only with parties it knows. CRM keeps no master data of parties: their names, roles and addresses stay in Party
 * (principle 7). The table is created by the module's migration.
 *
 * On `public.party.personal_data_erased` CRM erases what it holds of the person (ADR 0011), in one transaction: it
 * forgets the person's key, so the subject and notes of every stored interaction about the person and the detail of the
 * sources of its consents read as erased, and clears them from the timelines and the grants of consents. Only an
 * erasure of a later version than the last one applied does so (`erased_version`): a repeated or re-published erasure
 * must not forget the key of data given again after it (Party accepts such data, ADR 0008). An erasure arriving before
 * the registration is recorded with it. Parties registered before CRM was deployed arrive when Party re-publishes its
 * history (ADR 0010).
 */
final readonly class CrmParties implements KnownParties
{
    public const string TABLE = 'crm_parties';
    public const string PERSON_REGISTERED = 'public.party.person_registered';
    public const string ORGANIZATION_REGISTERED = 'public.party.organization_registered';
    public const string PERSONAL_DATA_ERASED = 'public.party.personal_data_erased';

    public function __construct(private ConnectionFactory $connectionFactory) {}

    /** @param array<string, mixed> $payload */
    #[Distributed]
    #[Deduplicated(MessageHeaders::PUBLIC_EVENT_ID, trackingName: 'crm.party.person_registered')]
    #[Asynchronous(CrmConfig::PARTY_EVENTS)]
    #[EventHandler(listenTo: self::PERSON_REGISTERED, endpointId: 'crm.party.person_registered')]
    public function whenPersonRegistered(array $payload): void
    {
        $this->record($payload['id'], 'person', (int) $payload['version']);
    }

    /** @param array<string, mixed> $payload */
    #[Distributed]
    #[Deduplicated(MessageHeaders::PUBLIC_EVENT_ID, trackingName: 'crm.party.organization_registered')]
    #[Asynchronous(CrmConfig::PARTY_EVENTS)]
    #[EventHandler(listenTo: self::ORGANIZATION_REGISTERED, endpointId: 'crm.party.organization_registered')]
    public function whenOrganizationRegistered(array $payload): void
    {
        $this->record($payload['id'], 'organization', (int) $payload['version']);
    }

    /** @param array<string, mixed> $payload */
    #[Distributed]
    #[Deduplicated(MessageHeaders::PUBLIC_EVENT_ID, trackingName: 'crm.party.personal_data_erased')]
    #[Asynchronous(CrmConfig::PARTY_EVENTS)]
    #[EventHandler(listenTo: self::PERSONAL_DATA_ERASED, endpointId: 'crm.party.personal_data_erased')]
    public function whenPersonalDataErased(array $payload, #[Reference(CrmPersonalDataKeys::SERVICE)] PersonalDataKeys $keys): void
    {
        $party = PartyId::ofString($payload['id']);
        $erasedNow = $this->connection()->fetchOne(
            'INSERT INTO ' . self::TABLE . " AS p (party_id, kind, version, erased_version) VALUES (:party, 'person', :version, :version)
             ON CONFLICT (party_id) DO UPDATE SET erased_version = EXCLUDED.erased_version
             WHERE p.erased_version IS NULL OR p.erased_version < EXCLUDED.erased_version
             RETURNING 1",
            ['party' => (string) $party, 'version' => (int) $payload['version']],
        );
        if ($erasedNow === false) {
            return;
        }
        $keys->forget($party);
        $this->connection()->executeStatement(
            'UPDATE ' . TimelineProjection::TABLE . ' SET subject = NULL, notes = NULL WHERE about = :party',
            ['party' => (string) $party],
        );
        $this->connection()->executeStatement(
            'UPDATE ' . ConsentsProjection::TABLE . ' SET source_detail = NULL WHERE party_id = :party',
            ['party' => (string) $party],
        );
        $this->connection()->executeStatement(
            'UPDATE ' . OpportunitiesProjection::TABLE . ' SET title = NULL, next_step = NULL WHERE party_id = :party',
            ['party' => (string) $party],
        );
        $this->connection()->executeStatement(
            'UPDATE ' . LeadsProjection::TABLE . ' SET first_name = NULL, last_name = NULL, name = NULL WHERE prospect_id = :party',
            ['party' => (string) $party],
        );
    }

    /** Before Party's event of it: the version is 0, so the event finds the party known and changes nothing. */
    public function registeredForLead(PartyId $party, bool $person): void
    {
        $this->record((string) $party, $person ? 'person' : 'organization', 0);
    }

    public function isKnown(PartyId $party): bool
    {
        return (bool) $this->connection()->fetchOne('SELECT 1 FROM ' . self::TABLE . ' WHERE party_id = :party', ['party' => (string) $party]);
    }

    public function isPerson(PartyId $party): bool
    {
        return (bool) $this->connection()->fetchOne('SELECT 1 FROM ' . self::TABLE . " WHERE party_id = :party AND kind = 'person'", ['party' => (string) $party]);
    }

    /**
     * The table; idempotent. Run by the module's migration: interactions are checked against it before the first party
     * arrives.
     *
     * @return list<string>
     */
    public static function schemaSql(): array
    {
        return [
            'CREATE TABLE IF NOT EXISTS ' . self::TABLE . ' (
                party_id UUID PRIMARY KEY,
                kind TEXT NOT NULL,
                version INTEGER NOT NULL,
                erased_version INTEGER
            )',
        ];
    }

    private function record(string $party, string $kind, int $version): void
    {
        $this->connection()->executeStatement(
            'INSERT INTO ' . self::TABLE . ' (party_id, kind, version) VALUES (:party, :kind, :version) ON CONFLICT (party_id) DO NOTHING',
            ['party' => PartyId::ofString($party)->value->toString(), 'kind' => $kind, 'version' => $version],
        );
    }

    private function connection(): Connection
    {
        return ReadModelConnection::of($this->connectionFactory);
    }
}
