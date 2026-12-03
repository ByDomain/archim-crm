<?php

declare(strict_types=1);

namespace ArchIM\Crm;

use ArchIM\Crm\Consent\ConsentChannel;
use ArchIM\Crm\Consent\ConsentPurpose;
use ArchIM\Crm\Consent\ConsentSource;
use ArchIM\Crm\Consent\ConsentTerms;
use ArchIM\Crm\Consent\LegalBasis;
use ArchIM\Crm\Consent\SourceKind;
use ArchIM\Crm\Fixtures\Consents;
use ArchIM\Crm\Fixtures\InMemoryKnownParties;
use ArchIM\Crm\PublishedLanguage\Command\GiveConsent;
use ArchIM\Crm\PublishedLanguage\Command\WithdrawConsent;
use ArchIM\Crm\PublishedLanguage\ConsentId;
use ArchIM\Crm\PublishedLanguage\Exception\ConsentNotAllowed;
use ArchIM\Crm\PublishedLanguage\PartyId;
use ArchIM\Crm\PublishedLanguage\PublicEvent;
use ArchIM\Messaging\PublicEvent as PublicEventContract;
use Ecotone\Lite\Test\FlowTestSupport;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ConsentTest extends TestCase
{
    private InMemoryKnownParties $parties;

    private PartyId $person;

    protected function setUp(): void
    {
        $this->parties = new InMemoryKnownParties();
        $this->parties->know($this->person = PartyId::random());
    }

    #[Test]
    public function a_consent_is_given_withdrawn_and_given_again_in_one_history_published_without_the_detail_of_its_source(): void
    {
        $ecotone = CrmTestSupport::bootstrap($this->parties);
        $consents = CrmTestSupport::consents($ecotone);
        $id = (string) ConsentId::of($this->person, ConsentPurpose::of('newsletter'), ConsentChannel::of('email'));

        $consents->give(Consents::newsletter($this->person));
        $consents->withdraw(Consents::withdrawNewsletter($this->person));
        $consents->give(Consents::newsletter($this->person, from: '2027-01-10T12:00:00+00:00', until: '2028-01-10T12:00:00+00:00'));

        self::assertEquals([
            new PublicEvent\ConsentGiven($id, 1, (string) $this->person, 'newsletter', 'email', 'consent', new \DateTimeImmutable('2026-12-01T10:00:00+00:00'), null, 'web-form'),
            new PublicEvent\ConsentWithdrawn($id, 2, (string) $this->person, 'newsletter', 'email', new \DateTimeImmutable('2026-12-15T08:30:00+00:00')),
            new PublicEvent\ConsentGiven($id, 3, (string) $this->person, 'newsletter', 'email', 'consent', new \DateTimeImmutable('2027-01-10T12:00:00+00:00'), new \DateTimeImmutable('2028-01-10T12:00:00+00:00'), 'web-form'),
        ], self::published($ecotone));
    }

    #[Test]
    public function giving_the_same_terms_again_or_withdrawing_again_changes_nothing_and_other_terms_are_recorded(): void
    {
        $ecotone = CrmTestSupport::bootstrap($this->parties);
        $consents = CrmTestSupport::consents($ecotone);
        $consents->give(Consents::newsletter($this->person));
        $ecotone->getRecordedEvents();

        $consents->give(Consents::newsletter($this->person));
        self::assertSame([], self::published($ecotone), 'the same terms');

        $consents->give(Consents::newsletter($this->person, basis: LegalBasis::LEGITIMATE_INTERESTS));
        self::assertCount(1, self::published($ecotone), 'another legal basis');

        $consents->withdraw(Consents::withdrawNewsletter($this->person));
        $consents->withdraw(Consents::withdrawNewsletter($this->person));
        self::assertCount(1, self::published($ecotone), 'withdrawn once');
    }

    #[Test]
    public function the_history_of_a_consent_is_never_rewritten_by_terms_given_again(): void
    {
        $consents = CrmTestSupport::consents(CrmTestSupport::bootstrap($this->parties));
        $consents->give(Consents::newsletter($this->person, from: '2026-01-01T00:00:00+00:00'));

        $this->assertRefused(fn() => $consents->give(Consents::newsletter($this->person, from: '2025-12-31T23:59:59+00:00', basis: LegalBasis::CONTRACT)), 'is not rewritten', 'before the terms it replaces');
        $consents->withdraw(Consents::withdrawNewsletter($this->person, at: '2026-03-01T00:00:00+00:00'));
        $this->assertRefused(fn() => $consents->give(Consents::newsletter($this->person, from: '2026-02-01T00:00:00+00:00')), 'is not rewritten', 'before the withdrawal');

        $consents->give(Consents::newsletter($this->person, from: '2026-03-01T00:00:00+00:00'));
        $this->addToAssertionCount(1);
    }

    #[Test]
    public function the_first_terms_may_start_before_they_are_recorded_and_moments_are_in_utc(): void
    {
        $consents = CrmTestSupport::consents(CrmTestSupport::bootstrap($this->parties));
        $paper = Consents::newsletter($this->person, from: '2020-05-04T00:00:00+00:00');

        $consents->give(new GiveConsent($paper->person, $paper->purpose, $paper->channel, $paper->terms, new \DateTimeImmutable('2026-12-01T10:00:00+00:00')));
        $this->addToAssertionCount(1);

        foreach ([
            'given' => fn() => new GiveConsent($paper->person, $paper->purpose, $paper->channel, $paper->terms, new \DateTimeImmutable('2026-12-01T11:00:00+01:00')),
            'withdrawn' => fn() => new WithdrawConsent($this->person, ConsentPurpose::of('newsletter'), ConsentChannel::of('email'), new \DateTimeImmutable('2026-12-01T11:00:00+01:00')),
        ] as $case => $command) {
            try {
                $command();
                self::fail('Accepted outside UTC: ' . $case);
            } catch (\InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    #[Test]
    public function a_consent_is_given_by_a_person_crm_knows_and_never_withdrawn_before_it_was_given(): void
    {
        $organization = PartyId::random();
        $this->parties->knowOrganization($organization);
        $consents = CrmTestSupport::consents(CrmTestSupport::bootstrap($this->parties));

        foreach ([PartyId::random(), $organization] as $party) {
            try {
                $consents->give(Consents::newsletter($party));
                self::fail('Given by ' . $party);
            } catch (ConsentNotAllowed $exception) {
                self::assertStringContainsString('is not a person known to CRM', $exception->getMessage());
            }
        }
        try {
            $consents->withdraw(Consents::withdrawNewsletter($this->person));
            self::fail('Withdrawn before it was given');
        } catch (ConsentNotAllowed $exception) {
            self::assertStringContainsString('was never given', $exception->getMessage());
        }
    }

    #[Test]
    public function a_consent_is_one_per_person_purpose_and_channel(): void
    {
        $email = ConsentId::of($this->person, ConsentPurpose::of('newsletter'), ConsentChannel::of('email'));

        self::assertEquals($email, ConsentId::of($this->person, ConsentPurpose::of('newsletter'), ConsentChannel::of('email')));
        self::assertNotEquals($email, ConsentId::of($this->person, ConsentPurpose::of('newsletter'), ConsentChannel::of('sms')));
        self::assertNotEquals($email, ConsentId::of($this->person, ConsentPurpose::of('offers'), ConsentChannel::of('email')));
        self::assertNotEquals($email, ConsentId::of(PartyId::random(), ConsentPurpose::of('newsletter'), ConsentChannel::of('email')));
    }

    #[Test]
    public function terms_are_valid_over_a_period_in_utc(): void
    {
        $source = new ConsentSource(SourceKind::of('web-form'));
        foreach ([
            'not UTC' => static fn() => new ConsentTerms(LegalBasis::CONSENT, new \DateTimeImmutable('2026-12-01T10:00:00+01:00'), null, $source),
            'ends before it starts' => static fn() => new ConsentTerms(LegalBasis::CONSENT, new \DateTimeImmutable('2026-12-01T10:00:00+00:00'), new \DateTimeImmutable('2026-12-01T10:00:00+00:00'), $source),
            'an erased source with a detail' => static fn() => new ConsentSource(SourceKind::of('web-form'), 'detail', erased: true),
            'not a purpose' => static fn() => ConsentPurpose::of('News Letter'),
        ] as $case => $terms) {
            try {
                $terms();
                self::fail('Accepted: ' . $case);
            } catch (\InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    private function assertRefused(callable $change, string $because, string $case): void
    {
        try {
            $change();
            self::fail('Allowed: ' . $case);
        } catch (ConsentNotAllowed $exception) {
            self::assertStringContainsString($because, $exception->getMessage(), $case);
        }
    }

    /** @return list<PublicEventContract> read once */
    private static function published(FlowTestSupport $ecotone): array
    {
        return array_values(array_filter($ecotone->getRecordedEvents(), static fn(object $event): bool => $event instanceof PublicEventContract));
    }
}
