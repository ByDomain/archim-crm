<?php

declare(strict_types=1);

namespace ArchIM\Crm\Infrastructure\Converter;

use ArchIM\Crm\CalendarDate;
use ArchIM\Crm\Opportunity\NextStep;
use ArchIM\Crm\Opportunity\OpportunityPlan;
use ArchIM\Crm\Opportunity\OpportunityTitle;
use ArchIM\Crm\PublishedLanguage\PartyId;
use ArchIM\PersonalData\PersonalDataSeal;
use ArchIM\Quantity\Money\Money;

/**
 * The title and the plan of an opportunity as stored, in the events of opportunities and of the leads that open them:
 * the title and the description of the next step sealed with the party's key (ADR 0011), read back as erased once it
 * is forgotten; values and days plain. Text already read as erased is stored as erased (`[]`), never sealed again:
 * sealing would create a new key and store an empty text that no longer reads as erased.
 */
final readonly class SealedOpportunityText
{
    private const array ERASED = [];

    public function __construct(private PersonalDataSeal $seal) {}

    /** @return array<string, string> */
    public function fromTitle(PartyId $party, OpportunityTitle $title): array
    {
        return $title->erased ? self::ERASED : $this->seal->seal($party, ['title' => $title->title]);
    }

    /** @param array<string, string> $stored */
    public function toTitle(PartyId $party, array $stored): OpportunityTitle
    {
        $title = $stored === self::ERASED ? null : $this->seal->open($party, $stored);

        return $title === null ? new OpportunityTitle('', erased: true) : new OpportunityTitle($title['title']);
    }

    /** @return array<string, mixed> */
    public function fromPlan(PartyId $party, OpportunityPlan $plan): array
    {
        return [
            'expectedValue' => $plan->expectedValue->toArray(),
            'expectedCloseOn' => $plan->expectedCloseOn->format(CalendarDate::FORMAT),
            'nextStep' => $plan->nextStep === null ? null : ['description' => $plan->nextStep->erased ? self::ERASED : $this->seal->seal($party, ['description' => $plan->nextStep->description]), 'dueOn' => $plan->nextStep->dueOn->format(CalendarDate::FORMAT)],
        ];
    }

    /** @param array<string, mixed> $plan */
    public function toPlan(PartyId $party, array $plan): OpportunityPlan
    {
        $nextStep = null;
        if ($plan['nextStep'] !== null) {
            $description = $plan['nextStep']['description'] === self::ERASED ? null : $this->seal->open($party, $plan['nextStep']['description']);
            $nextStep = new NextStep($description['description'] ?? '', CalendarDate::of($plan['nextStep']['dueOn']), erased: $description === null);
        }

        return new OpportunityPlan(Money::fromArray($plan['expectedValue']), CalendarDate::of($plan['expectedCloseOn']), $nextStep);
    }
}
