<?php

declare(strict_types=1);

namespace ArchIM\Crm\Opportunity;

use ArchIM\Crm\CalendarDate;
use ArchIM\Quantity\Money\Money;
use Assert\Assertion;

/**
 * The plan of an opportunity (the archetype of plan and execution): the value expected and the day it is expected to
 * close, and the next step when one is planned. Every revision is kept, so that the forecast can be compared with what
 * happened.
 */
final readonly class OpportunityPlan
{
    public function __construct(
        public Money $expectedValue,
        public \DateTimeImmutable $expectedCloseOn,
        public ?NextStep $nextStep = null,
    ) {
        Assertion::false($expectedValue->isNegative(), 'An expected value is not negative');
        CalendarDate::assertDate($expectedCloseOn, 'The day an opportunity is expected to close');
    }

    public function equals(self $other): bool
    {
        return $this->expectedValue->currency() === $other->expectedValue->currency()
            && $this->expectedValue->value() === $other->expectedValue->value()
            && $this->expectedCloseOn == $other->expectedCloseOn
            && ($this->nextStep === null ? $other->nextStep === null : $other->nextStep !== null && $this->nextStep->equals($other->nextStep));
    }
}
