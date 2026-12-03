<?php

declare(strict_types=1);

namespace ArchIM\Crm\Infrastructure\Converter;

/**
 * The stored shape of moments inside CRM's private events and read models: ISO 8601 with microseconds, in UTC.
 *
 * @internal
 */
final class StoredValues
{
    public const string DATE_FORMAT = 'Y-m-d\TH:i:s.uP';

    public static function date(\DateTimeImmutable $date): string
    {
        return $date->format(self::DATE_FORMAT);
    }

    public static function toDate(string $date): \DateTimeImmutable
    {
        return \DateTimeImmutable::createFromFormat(self::DATE_FORMAT, $date) ?: throw new \InvalidArgumentException('Not a stored date: ' . $date);
    }
}
