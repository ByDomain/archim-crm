<?php

declare(strict_types=1);

namespace ArchIM\Crm\PublishedLanguage\PublicEvent;

use ArchIM\Messaging\FactOfAggregate;
use ArchIM\Messaging\PublicEvent;

/** The interaction `id` corrected: its whole new kind, moment and participants, in the shape of `interaction_recorded`. */
final readonly class InteractionAmended implements PublicEvent
{
    use FactOfAggregate;

    public const string PUBLIC_NAME = 'public.crm.interaction_amended';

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
