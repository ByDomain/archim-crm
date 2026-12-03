<?php

declare(strict_types=1);

namespace ArchIM\Crm\ReadModel;

use ArchIM\Crm\CalendarDate;
use Assert\Assertion;

/** The open opportunities expected to close from `from` to `until`, both days included. */
final readonly class Forecast
{
    public function __construct(
        public \DateTimeImmutable $from,
        public \DateTimeImmutable $until,
    ) {
        CalendarDate::assertDate($from, 'The first day of a forecast');
        CalendarDate::assertDate($until, 'The last day of a forecast');
        Assertion::true($until >= $from, 'A forecast ends no earlier than it starts');
    }
}
