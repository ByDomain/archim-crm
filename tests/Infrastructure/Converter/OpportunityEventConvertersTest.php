<?php

declare(strict_types=1);

namespace ArchIM\Crm\Infrastructure\Converter;

use ArchIM\Crm\Event;
use ArchIM\Crm\Fixtures\Opportunities;
use ArchIM\Crm\Opportunity\LossReason;
use ArchIM\Crm\Opportunity\NextStep;
use ArchIM\Crm\Opportunity\OpportunityPlan;
use ArchIM\Crm\Opportunity\OpportunityTitle;
use ArchIM\Crm\Opportunity\PipelineStage;
use ArchIM\Crm\Opportunity\StageName;
use ArchIM\Crm\PublishedLanguage\InteractionId;
use ArchIM\Crm\PublishedLanguage\OpportunityId;
use ArchIM\Crm\PublishedLanguage\PartyId;
use ArchIM\PersonalData\InMemoryPersonalDataKeys;
use ArchIM\Quantity\Money\Money;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class OpportunityEventConvertersTest extends TestCase
{
    private const string AT = '2026-12-02T10:00:00+00:00';

    #[Test]
    public function every_event_reads_back_whole_with_its_title_and_next_step_sealed(): void
    {
        $converters = new OpportunityEventConverters(new InMemoryPersonalDataKeys());
        $id = OpportunityId::random();
        $party = PartyId::random();
        $open = Opportunities::open($party, $id);
        $at = new \DateTimeImmutable(self::AT);

        foreach ([
            [new Event\OpportunityOpened($id, $party, $open->title, new PipelineStage(StageName::of('qualification'), 10), $open->plan, $at), 'Opened'],
            [new Event\OpportunityMoved($id, $party, new PipelineStage(StageName::of('proposal'), 40), $at), 'Moved'],
            [new Event\OpportunityPlanRevised($id, $party, Opportunities::plan(amount: '15000.50', step: null), $at), 'PlanRevised'],
            [new Event\InteractionLinked($id, $party, InteractionId::random(), $at), 'InteractionLinked'],
            [new Event\OpportunityWon($id, $party, Money::of('14500', 'PLN'), $at), 'Won'],
            [new Event\OpportunityLost($id, $party, LossReason::of('price'), $at), 'Lost'],
            [new Event\OpportunityClientRoleAdded($id, $party), 'ClientRoleAdded'],
            [new Event\OpportunityClientRoleRefused($id, $party, 'Party is not registered'), 'ClientRoleRefused'],
        ] as [$event, $name]) {
            $stored = json_encode($converters->{'from' . $name}($event), \JSON_THROW_ON_ERROR);
            self::assertStringNotContainsString('ACME', $stored);
            self::assertStringNotContainsString('ofertę', $stored);
            self::assertEquals($event, $converters->{'to' . $name}(json_decode($stored, true, flags: \JSON_THROW_ON_ERROR)), $name);
        }
    }

    #[Test]
    public function once_the_party_s_key_is_forgotten_the_title_and_next_step_read_as_erased_and_the_forecast_stays(): void
    {
        $keys = new InMemoryPersonalDataKeys();
        $converters = new OpportunityEventConverters($keys);
        $party = PartyId::random();
        $open = Opportunities::open($party);
        $event = new Event\OpportunityOpened($open->opportunityId, $party, $open->title, new PipelineStage(StageName::of('qualification'), 10), $open->plan, new \DateTimeImmutable(self::AT));
        $stored = json_decode(json_encode($converters->fromOpened($event), \JSON_THROW_ON_ERROR), true, flags: \JSON_THROW_ON_ERROR);

        $keys->forget($party);
        $read = $converters->toOpened($stored);

        self::assertTrue($read->title->erased);
        self::assertTrue($read->plan->nextStep?->erased);
        self::assertEquals($event->plan->nextStep?->dueOn, $read->plan->nextStep?->dueOn);
        self::assertSame(['12000', 'PLN', '2027-03-31'], [$read->plan->expectedValue->value(), $read->plan->expectedValue->currency(), $read->plan->expectedCloseOn->format('Y-m-d')]);
    }

    /** An opportunity opened by a lead whose party was erased in the meantime carries its text as erased (ADR 0011). */
    #[Test]
    public function text_already_erased_is_stored_as_erased_and_never_sealed_again(): void
    {
        $keys = new InMemoryPersonalDataKeys();
        $converters = new OpportunityEventConverters($keys);
        $party = PartyId::random();
        $plan = new OpportunityPlan(Money::of('12000', 'PLN'), new \DateTimeImmutable('2027-03-31T00:00:00+00:00'), new NextStep('', new \DateTimeImmutable('2027-01-15T00:00:00+00:00'), erased: true));
        $event = new Event\OpportunityOpened(OpportunityId::random(), $party, new OpportunityTitle('', erased: true), new PipelineStage(StageName::of('qualification'), 10), $plan, new \DateTimeImmutable(self::AT));

        $read = $converters->toOpened(json_decode(json_encode($converters->fromOpened($event), \JSON_THROW_ON_ERROR), true, flags: \JSON_THROW_ON_ERROR));

        self::assertEquals($event, $read, 'read back as erased');
        self::assertNull($keys->keyOf($party), 'no key made for it');
    }
}
