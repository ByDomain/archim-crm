<?php

declare(strict_types=1);

namespace ArchIM\Crm;

use ArchIM\Crm\Consent\ConsentChannel;
use ArchIM\Crm\Consent\ConsentSource;
use ArchIM\Crm\Consent\ConsentTerms;
use ArchIM\Crm\Consent\LegalBasis;
use ArchIM\Crm\Consent\SourceKind;
use ArchIM\Crm\Fixtures\Interactions;
use ArchIM\Crm\Fixtures\Leads;
use ArchIM\Crm\Fixtures\Opportunities;
use ArchIM\Crm\Lead\DisqualificationReason;
use ArchIM\Crm\Lead\Prospect;
use ArchIM\Crm\Opportunity\ConfiguredPipeline;
use ArchIM\Crm\Opportunity\LossReason;
use ArchIM\Crm\Opportunity\NextStep;
use ArchIM\Crm\Opportunity\OpportunityTitle;
use ArchIM\Crm\Opportunity\PipelineStage;
use ArchIM\Crm\Opportunity\StageName;
use ArchIM\Crm\PublishedLanguage\Command\CaptureLead;
use ArchIM\Crm\PublishedLanguage\Command\ConvertLead;
use ArchIM\Crm\PublishedLanguage\Command\ConvertLeadToKnownParty;
use ArchIM\Crm\PublishedLanguage\Command\DisqualifyLead;
use ArchIM\Crm\PublishedLanguage\Command\EraseLeadPersonalData;
use ArchIM\Crm\PublishedLanguage\Command\LinkInteraction;
use ArchIM\Crm\PublishedLanguage\Command\LoseOpportunity;
use ArchIM\Crm\PublishedLanguage\Command\OpenOpportunity;
use ArchIM\Crm\PublishedLanguage\Command\QualifyLead;
use ArchIM\Crm\PublishedLanguage\Command\ReviseOpportunityPlan;
use ArchIM\Crm\PublishedLanguage\Command\WinOpportunity;
use ArchIM\Crm\PublishedLanguage\InteractionId;
use ArchIM\Crm\PublishedLanguage\LeadId;
use ArchIM\Crm\PublishedLanguage\OpportunityId;
use ArchIM\Crm\PublishedLanguage\PartyId;
use ArchIM\Quantity\Money\Money;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** The values and commands of CRM: what each refuses, and why. */
final class ValuesTest extends TestCase
{
    private const string NOT_UTC = '2026-12-02T11:00:00+01:00';
    private const string DAY = '2027-01-15T00:00:00+00:00';

    /** @return iterable<string, array{\Closure(): mixed, string}> */
    public static function moment_not_in_utc_provider(): iterable
    {
        $at = new \DateTimeImmutable(self::NOT_UTC);

        yield 'capture' => [static fn() => new CaptureLead(LeadId::random(), Prospect::organization('ACME'), $at), 'A lead is captured at a moment in UTC'];
        yield 'qualification' => [static fn() => new QualifyLead(LeadId::random(), $at), 'A lead is qualified at a moment in UTC'];
        yield 'disqualification' => [static fn() => new DisqualifyLead(LeadId::random(), DisqualificationReason::of('no-budget'), $at), 'A lead is disqualified at a moment in UTC'];
        yield 'conversion' => [static fn() => new ConvertLead(LeadId::random(), Leads::proposed(), $at), 'A lead is converted at a moment in UTC'];
        yield 'conversion to a known party' => [static fn() => new ConvertLeadToKnownParty(LeadId::random(), PartyId::random(), Leads::proposed(), $at), 'A lead is converted at a moment in UTC'];
        yield 'erasure' => [static fn() => new EraseLeadPersonalData(LeadId::random(), $at), 'A lead\'s personal data is erased at a moment in UTC'];
        yield 'opening' => [static fn() => new OpenOpportunity(OpportunityId::random(), PartyId::random(), new OpportunityTitle('ACME'), StageName::of('proposal'), Opportunities::plan(), $at), 'An opportunity is opened at a moment in UTC'];
        yield 'revision' => [static fn() => new ReviseOpportunityPlan(OpportunityId::random(), Opportunities::plan(), $at), 'A plan is revised at a moment in UTC'];
        yield 'link' => [static fn() => new LinkInteraction(OpportunityId::random(), InteractionId::random(), $at), 'An interaction is linked at a moment in UTC'];
        yield 'win' => [static fn() => new WinOpportunity(OpportunityId::random(), Money::of('1', 'PLN'), $at), 'An opportunity is won at a moment in UTC'];
        yield 'loss' => [static fn() => new LoseOpportunity(OpportunityId::random(), LossReason::of('price'), $at), 'An opportunity is lost at a moment in UTC'];
        yield 'end of a consent' => [static fn() => new ConsentTerms(LegalBasis::CONSENT, new \DateTimeImmutable('2026-12-01T10:00:00+00:00'), $at, new ConsentSource(SourceKind::of('web-form'))), 'A consent is valid until a moment in UTC'];
    }

    /** @param \Closure(): mixed $make */
    #[Test]
    #[DataProvider('moment_not_in_utc_provider')]
    public function every_command_takes_its_moment_in_utc(\Closure $make, string $reason): void
    {
        $this->assertRefused($make, $reason);
    }

    #[Test]
    public function a_word_of_a_vocabulary_has_up_to_64_characters(): void
    {
        self::assertSame(64, \strlen(StageName::of(str_repeat('a', 64))->name));
    }

    /** @return iterable<string, array{\Closure(): mixed, string}> */
    public static function malformed_word_provider(): iterable
    {
        yield 'channel of consent' => [static fn() => ConsentChannel::of('E Mail'), '"E Mail" is not a channel of consent: lowercase words joined by hyphens'];
        yield 'kind of source' => [static fn() => SourceKind::of('Web Form'), '"Web Form" is not a kind of source: lowercase words joined by hyphens'];
        yield 'reason of a disqualification' => [static fn() => DisqualificationReason::of('No Budget'), '"No Budget" is not a reason of a disqualification: lowercase words joined by hyphens'];
        yield 'reason of a loss' => [static fn() => LossReason::of('Too Expensive'), '"Too Expensive" is not a reason of a loss: lowercase words joined by hyphens'];
        yield 'stage' => [static fn() => StageName::of('Proposal'), '"Proposal" is not a stage: lowercase words joined by hyphens'];
        yield 'stage too long' => [static fn() => StageName::of(str_repeat('a', 65)), 'A stage has at most 64 characters'];
    }

    /** @param \Closure(): mixed $make */
    #[Test]
    #[DataProvider('malformed_word_provider')]
    public function the_words_of_the_vocabularies_are_lowercase_words_joined_by_hyphens_up_to_64_characters(\Closure $make, string $reason): void
    {
        $this->assertRefused($make, $reason);
    }

    #[Test]
    public function texts_may_be_as_long_as_their_limits(): void
    {
        self::assertSame(self::text(1000), new ConsentSource(SourceKind::of('web-form'), self::text(1000))->detail);
        self::assertSame(self::text(255), Interactions::call(subject: self::text(255))->subject);
        self::assertSame(self::text(255), new NextStep(self::text(255), new \DateTimeImmutable(self::DAY))->description);
        self::assertSame(self::text(255), new OpportunityTitle(self::text(255))->title);
        self::assertSame(self::text(200), (string) Prospect::person(self::text(200), self::text(200))->lastName);
    }

    /** @return iterable<string, array{\Closure(): mixed, string}> */
    public static function malformed_text_provider(): iterable
    {
        yield 'detail of a source too long' => [static fn() => new ConsentSource(SourceKind::of('web-form'), self::text(1001)), 'The detail of a source has at most 1000 characters'];
        yield 'subject too long' => [static fn() => Interactions::call(subject: self::text(256)), 'A subject has at most 255 characters'];
        yield 'next step too long' => [static fn() => new NextStep(self::text(256), new \DateTimeImmutable(self::DAY)), 'A next step has at most 255 characters'];
        yield 'title too long' => [static fn() => new OpportunityTitle(self::text(256)), 'A title has at most 255 characters'];
        yield 'erased title not empty' => [static fn() => new OpportunityTitle('ACME', erased: true), 'An erased title is empty'];
        yield 'blank first name' => [static fn() => Prospect::person(' ', 'Kowalska'), 'A prospect has a first name'];
        yield 'blank last name' => [static fn() => Prospect::person('Ewa', ' '), 'A prospect has a last name'];
        yield 'first name too long' => [static fn() => Prospect::person(self::text(201), 'Kowalska'), 'The first name of a prospect is at most 200 characters'];
        yield 'last name too long' => [static fn() => Prospect::person('Ewa', self::text(201)), 'The last name of a prospect is at most 200 characters'];
        yield 'blank organization name' => [static fn() => Prospect::organization(' '), 'A prospect has a name'];
        yield 'organization name too long' => [static fn() => Prospect::organization(self::text(201)), 'The name of a prospect is at most 200 characters'];
        yield 'erased prospect of no kind' => [static fn() => Prospect::erased('robot'), 'A prospect is a person or an organization'];
    }

    /** @param \Closure(): mixed $make */
    #[Test]
    #[DataProvider('malformed_text_provider')]
    public function texts_are_bounded(\Closure $make, string $reason): void
    {
        $this->assertRefused($make, $reason);
    }

    #[Test]
    public function a_stage_has_a_probability_from_0_to_100_percent(): void
    {
        self::assertSame([0, 100], [new PipelineStage(StageName::of('lead'), 0)->probability, new PipelineStage(StageName::of('won'), 100)->probability]);
    }

    /** @return iterable<string, array{\Closure(): mixed, string}> */
    public static function malformed_pipeline_provider(): iterable
    {
        yield 'probability below 0' => [static fn() => new PipelineStage(StageName::of('lead'), -1), 'The probability of a stage is 0 to 100 percent'];
        yield 'probability above 100' => [static fn() => new PipelineStage(StageName::of('won'), 101), 'The probability of a stage is 0 to 100 percent'];
        yield 'no stages' => [static fn() => new ConfiguredPipeline([]), 'A pipeline has at least one stage'];
        yield 'next step due at a time of day' => [static fn() => new NextStep('Zadzwonić', new \DateTimeImmutable('2027-01-15T10:00:00+00:00')), 'The day a next step is due is a calendar date: midnight UTC'];
    }

    /** @param \Closure(): mixed $make */
    #[Test]
    #[DataProvider('malformed_pipeline_provider')]
    public function a_pipeline_has_stages_with_a_probability_from_0_to_100_percent(\Closure $make, string $reason): void
    {
        $this->assertRefused($make, $reason);
    }

    #[Test]
    public function a_calendar_date_is_read_as_midnight_utc(): void
    {
        self::assertEquals(new \DateTimeImmutable(self::DAY), CalendarDate::of('2027-01-15'));
    }

    /** @return iterable<string, array{string}> */
    public static function not_a_calendar_date_provider(): iterable
    {
        yield 'another format' => ['15.01.2027'];
        yield 'a day that does not exist' => ['2027-02-30'];
    }

    #[Test]
    #[DataProvider('not_a_calendar_date_provider')]
    public function a_calendar_date_is_a_day_that_exists(string $date): void
    {
        $this->assertRefused(static fn() => CalendarDate::of($date), 'Not a calendar date: ' . $date);
    }

    #[Test]
    public function the_same_plan_is_the_same_value_amount_day_and_next_step(): void
    {
        $step = new NextStep('Wysłać ofertę', new \DateTimeImmutable(self::DAY));

        self::assertTrue($step->equals(new NextStep('Wysłać ofertę', new \DateTimeImmutable(self::DAY))));
        self::assertFalse($step->equals(new NextStep('Zadzwonić', new \DateTimeImmutable(self::DAY))));
        self::assertFalse($step->equals(new NextStep('Wysłać ofertę', new \DateTimeImmutable('2027-01-16T00:00:00+00:00'))));
        self::assertFalse(new NextStep('', new \DateTimeImmutable(self::DAY), erased: true)->equals(new NextStep('', new \DateTimeImmutable('2027-01-16T00:00:00+00:00'), erased: true)));
        self::assertTrue(Opportunities::plan()->equals(Opportunities::plan()));
        self::assertFalse(Opportunities::plan()->equals(Opportunities::plan(step: 'Zadzwonić')));
        self::assertFalse(Opportunities::plan()->equals(Opportunities::plan(step: null)));
        self::assertFalse(Opportunities::plan(step: null)->equals(Opportunities::plan()));
    }

    #[Test]
    public function a_lead_becomes_a_party_and_opens_an_opportunity_of_its_own(): void
    {
        $lead = LeadId::random();
        $other = LeadId::random();

        self::assertTrue($lead->partyItBecomes()->equals(LeadId::ofString((string) $lead)->partyItBecomes()));
        self::assertFalse($lead->partyItBecomes()->equals($other->partyItBecomes()));
        self::assertFalse($lead->opportunityItOpens()->equals($other->opportunityItOpens()));
        self::assertNotSame((string) $lead->partyItBecomes(), (string) $lead->opportunityItOpens());

        $known = LeadId::ofString('3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b');
        self::assertSame(
            ['4a2df003-b83e-5020-b17a-7b02feb95f79', 'd13fd564-027d-58fa-b392-85cdd76fd004'],
            [(string) $known->partyItBecomes(), (string) $known->opportunityItOpens()],
            'never changed: Party, the keys of personal data and opportunities already hold these ids',
        );
    }

    /** @param \Closure(): mixed $make */
    private function assertRefused(\Closure $make, string $reason): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage($reason);

        $make();
    }

    private static function text(int $length): string
    {
        return str_repeat('ą', $length);
    }
}
