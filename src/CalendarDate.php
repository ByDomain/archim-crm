<?php

declare(strict_types=1);

namespace ArchIM\Crm;

use Assert\Assertion;

/**
 * A calendar date without time (timestamps.md): a `\DateTimeImmutable` at midnight UTC, stored and exchanged as
 * `Y-m-d`.
 *
 * @internal
 */
final class CalendarDate
{
    public const string FORMAT = 'Y-m-d';

    public static function assertDate(\DateTimeImmutable $date, string $of): void
    {
        Assertion::same($date->format('H:i:s.u P'), '00:00:00.000000 +00:00', \sprintf('%s is a calendar date: midnight UTC', $of));
    }

    public static function of(string $date): \DateTimeImmutable
    {
        $parsed = \DateTimeImmutable::createFromFormat('!' . self::FORMAT, $date, new \DateTimeZone('UTC'));
        Assertion::isInstanceOf($parsed, \DateTimeImmutable::class, \sprintf('Not a calendar date: %s', $date));
        Assertion::same($parsed->format(self::FORMAT), $date, \sprintf('Not a calendar date: %s', $date));

        return $parsed;
    }
}
