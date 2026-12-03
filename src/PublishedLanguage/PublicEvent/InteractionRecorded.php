<?php

declare(strict_types=1);

namespace ArchIM\Crm\PublishedLanguage\PublicEvent;

use ArchIM\Messaging\FactOfAggregate;
use ArchIM\Messaging\PublicEvent;

/**
 * An interaction `id` about the party `about`: its `kind`, the moment it `occurredAt` and the other parties in their
 * roles. The subject and the notes are personal data and stay in CRM (ADR 0011).
 */
final readonly class InteractionRecorded implements PublicEvent
{
    use FactOfAggregate;

    public const string PUBLIC_NAME = 'public.crm.interaction_recorded';

    /** @param list<array{party: string, role: string}> $participants */
    public function __construct(
        public string $id,
        public int $version,
        public string $about,
        public string $kind,
        public \DateTimeImmutable $occurredAt,
        public array $participants,
    ) {}

    public static function publicName(): string
    {
        return self::PUBLIC_NAME;
    }
}
