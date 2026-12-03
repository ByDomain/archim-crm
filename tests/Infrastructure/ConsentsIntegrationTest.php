<?php

declare(strict_types=1);

namespace ArchIM\Crm\Infrastructure;

use ArchIM\Contract\Party\PartyContract;
use ArchIM\Crm\Consent;
use ArchIM\Crm\Consent\ConsentChannel;
use ArchIM\Crm\Consent\ConsentPurpose;
use ArchIM\Crm\Consent\LegalBasis;
use ArchIM\Crm\Fixtures\Consents;
use ArchIM\Crm\Infrastructure\Config\CrmConfig;
use ArchIM\Crm\Infrastructure\Party\CrmParties;
use ArchIM\Crm\PublishedLanguage\ConsentGateway;
use ArchIM\Crm\PublishedLanguage\Exception\ConsentNotAllowed;
use ArchIM\Crm\PublishedLanguage\PartyId;
use ArchIM\Crm\ReadModel\ConsentGrant;
use ArchIM\Crm\ReadModel\CrmQueriesGateway;
use ArchIM\Crm\ReadModel\MayCommunicate;
use ArchIM\Messaging\MessageHeaders;
use ArchIM\Messaging\Outbox\OutboxConfig;
use ArchIM\Testing\JsonSchemaContract;
use Ecotone\Lite\Test\FlowTestSupport;
use Ecotone\Messaging\Conversion\MediaType;
use Ecotone\Modelling\EventBus;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Ramsey\Uuid\Uuid;

/**
 * Consents on real PostgreSQL (phase 4b): whether communication was allowed at a moment, over the whole history of a
 * consent, and the erasure of the detail of its source with the person (ADR 0011), while the consent stays provable.
 */
#[Group('integration')]
final class ConsentsIntegrationTest extends TestCase
{
    private const string PARTY_SCHEMAS = PartyContract::PUBLIC_EVENTS;

    protected function setUp(): void
    {
        CrmDatabase::requireDatabase($this);
        CrmDatabase::clearChannel(OutboxConfig::CHANNEL);
    }

    #[Test]
    public function communication_is_allowed_only_while_a_consent_is_in_force(): void
    {
        $ecotone = CrmDatabase::bootstrap();
        $person = $this->registeredPerson($ecotone);
        $consents = $ecotone->getGateway(ConsentGateway::class);
        $consents->give(Consents::newsletter($person, from: '2026-12-01T10:00:00+00:00'));
        $consents->give(Consents::newsletter($person, from: '2026-12-10T00:00:00+00:00', until: '2026-12-13T00:00:00+00:00', basis: LegalBasis::LEGITIMATE_INTERESTS));
        $consents->withdraw(Consents::withdrawNewsletter($person, at: '2026-12-15T08:30:00+00:00'));
        $consents->give(Consents::newsletter($person, from: '2027-01-10T12:00:00+00:00', until: '2027-02-10T12:00:00+00:00'));

        self::assertSame([
            '2026-11-30T23:59:59+00:00' => null,
            '2026-12-01T10:00:00+00:00' => 'consent',
            '2026-12-09T23:59:59+00:00' => 'consent',
            '2026-12-10T00:00:00+00:00' => 'legitimate_interests',
            '2026-12-12T23:59:59+00:00' => 'legitimate_interests',
            '2026-12-13T00:00:00+00:00' => null,
            '2027-01-10T12:00:00+00:00' => 'consent',
            '2027-02-10T12:00:00+00:00' => null,
        ], array_map(fn(string $at): ?string => $this->inForce($ecotone, $person, 'email', $at)?->legalBasis, array_combine($moments = [
            '2026-11-30T23:59:59+00:00', '2026-12-01T10:00:00+00:00', '2026-12-09T23:59:59+00:00', '2026-12-10T00:00:00+00:00',
            '2026-12-12T23:59:59+00:00', '2026-12-13T00:00:00+00:00', '2027-01-10T12:00:00+00:00', '2027-02-10T12:00:00+00:00',
        ], $moments)), 'before, given, replaced by other terms which end, never back to the replaced ones, given again until a moment');
        self::assertNull($this->inForce($ecotone, $person, 'sms', '2026-12-05T00:00:00+00:00'), 'another channel');
        self::assertSame(
            [['2026-12-10T00:00:00+00:00', 'replaced'], ['2026-12-15T08:30:00+00:00', 'withdrawn'], [null, null]],
            array_map(static fn(ConsentGrant $grant): array => [$grant->endsAt?->format(\DATE_ATOM), $grant->endedBy], $ecotone->getGateway(CrmQueriesGateway::class)->consentsOf($person)),
            'the whole history: replaced, withdrawn, in force',
        );
    }

    /** GDPR article 7(3): after a withdrawal nothing applies, also terms replaced by others not in force yet. */
    #[Test]
    public function a_withdrawal_before_the_replacing_terms_start_ends_the_terms_they_replace(): void
    {
        $ecotone = CrmDatabase::bootstrap();
        $person = $this->registeredPerson($ecotone);
        $consents = $ecotone->getGateway(ConsentGateway::class);
        $consents->give(Consents::newsletter($person, from: '2026-01-01T00:00:00+00:00'));
        $consents->give(Consents::newsletter($person, from: '2026-03-01T00:00:00+00:00', basis: LegalBasis::CONTRACT));

        $consents->withdraw(Consents::withdrawNewsletter($person, at: '2026-02-10T00:00:00+00:00'));

        self::assertSame('consent', $this->inForce($ecotone, $person, 'email', '2026-02-09T23:59:59+00:00')?->legalBasis);
        self::assertNull($this->inForce($ecotone, $person, 'email', '2026-02-20T00:00:00+00:00'));
        self::assertNull($this->inForce($ecotone, $person, 'email', '2026-03-05T00:00:00+00:00'));
        self::assertSame(
            [['2026-02-10T00:00:00+00:00', 'withdrawn'], ['2026-02-10T00:00:00+00:00', 'withdrawn']],
            array_map(static fn(ConsentGrant $grant): array => [$grant->endsAt?->format(\DATE_ATOM), $grant->endedBy], $ecotone->getGateway(CrmQueriesGateway::class)->consentsOf($person)),
        );
    }

    #[Test]
    public function a_consent_is_refused_until_crm_knows_the_person_from_party(): void
    {
        $ecotone = CrmDatabase::bootstrap();
        $person = PartyId::random();

        try {
            $ecotone->getGateway(ConsentGateway::class)->give(Consents::newsletter($person));
            self::fail('Party\'s event has not arrived yet');
        } catch (ConsentNotAllowed) {
        }
        $this->deliver($ecotone, CrmParties::PERSON_REGISTERED, $person, 1);

        $ecotone->getGateway(ConsentGateway::class)->give(Consents::newsletter($person));
        $organization = PartyId::random();
        $this->deliver($ecotone, CrmParties::ORGANIZATION_REGISTERED, $organization, 1);
        try {
            $ecotone->getGateway(ConsentGateway::class)->give(Consents::newsletter($organization));
            self::fail('An organization gives no consent');
        } catch (ConsentNotAllowed $exception) {
            self::assertStringContainsString('is not a person', $exception->getMessage());
        }
        self::assertNotNull($this->inForce($ecotone, $person, 'email', '2026-12-02T00:00:00+00:00'));
    }

    #[Test]
    public function an_erased_person_s_consent_stays_provable_without_the_detail_of_its_source(): void
    {
        $ecotone = CrmDatabase::bootstrap();
        $person = $this->registeredPerson($ecotone);
        $unique = bin2hex(random_bytes(6));
        $ecotone->getGateway(ConsentGateway::class)->give(Consents::newsletter($person, detail: 'Formularz ' . $unique));
        self::assertStringNotContainsString($unique, CrmDatabase::storedEventsOf(Consent::STREAM, (string) Consents::newsletter($person)->consentId), 'sealed in the event store');

        $this->deliver($ecotone, CrmParties::PERSONAL_DATA_ERASED, $person, 3, ['erasedAt' => '2026-12-20T09:00:00+00:00']);

        $grant = $this->inForce($ecotone, $person, 'email', '2026-12-21T00:00:00+00:00');
        self::assertNotNull($grant, 'still in force: the erasure of personal data is not a withdrawal');
        self::assertSame(['consent', 'web-form', null], [$grant->legalBasis, $grant->sourceKind, $grant->sourceDetail]);
    }

    private function registeredPerson(FlowTestSupport $ecotone): PartyId
    {
        $this->deliver($ecotone, CrmParties::PERSON_REGISTERED, $person = PartyId::random(), 1);

        return $person;
    }

    /** @param array<string, mixed> $fields */
    private function deliver(FlowTestSupport $ecotone, string $publicName, PartyId $party, int $version, array $fields = []): void
    {
        $payload = ['id' => (string) $party, 'version' => $version] + $fields + JsonSchemaContract::examples(self::PARTY_SCHEMAS . $publicName . '.json')[0];
        JsonSchemaContract::assertMatches(self::PARTY_SCHEMAS . $publicName . '.json', $payload);
        $ecotone->getGateway(EventBus::class)->publishWithRouting($publicName, json_encode($payload, \JSON_THROW_ON_ERROR), MediaType::APPLICATION_JSON, [
            MessageHeaders::PUBLIC_EVENT_ID => Uuid::uuid4()->toString(),
            MessageHeaders::PUBLIC_EVENT_OCCURRED_AT => time(),
        ]);
        CrmDatabase::drain($ecotone, CrmConfig::PARTY_EVENTS);
    }

    private function inForce(FlowTestSupport $ecotone, PartyId $person, string $channel, string $at): ?ConsentGrant
    {
        return $ecotone->getGateway(CrmQueriesGateway::class)->consentInForce(new MayCommunicate($person, ConsentPurpose::of('newsletter'), ConsentChannel::of($channel), new \DateTimeImmutable($at)));
    }
}
