<?php

declare(strict_types=1);

namespace ArchIM\Crm\Opportunity;

use ArchIM\Crm\CalendarDate;
use Assert\Assertion;

/**
 * What is planned next and by which day. The description is free text about the party, sealed with its key (ADR 0011);
 * read after the erasure the step is `erased`, with an empty description, and keeps its day.
 */
final readonly class NextStep
{
    public function __construct(
        public string $description,
        public \DateTimeImmutable $dueOn,
        public bool $erased = false,
    ) {
        if ($erased) {
            Assertion::same($description, '', 'An erased next step has no description');
        } else {
            Assertion::notBlank(trim($description), 'A next step is described');
        }
        Assertion::maxLength($description, 255, 'A next step has at most 255 characters');
        CalendarDate::assertDate($dueOn, 'The day a next step is due');
    }

    public function equals(self $other): bool
    {
        return $this->description === $other->description && $this->dueOn == $other->dueOn && $this->erased === $other->erased;
    }
}
