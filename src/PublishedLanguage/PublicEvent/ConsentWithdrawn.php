<?php

declare(strict_types=1);

namespace ArchIM\Crm\PublishedLanguage\PublicEvent;

use ArchIM\Messaging\FactOfAggregate;
use ArchIM\Messaging\PublicEvent;

/** The consent `id` of the person `party` for `purpose` through `channel` is withdrawn from `withdrawnAt` on, included. */
final readonly class ConsentWithdrawn implements PublicEvent
{
    use FactOfAggregate;

    public const string PUBLIC_NAME = 'public.crm.consent_withdrawn';

    public function __construct(
        public string $id,
        public int $version,
        public string $party,
        public string $purpose,
        public string $channel,
        public \DateTimeImmutable $withdrawnAt,
    ) {}

    public static function publicName(): string
    {
        return self::PUBLIC_NAME;
    }
}
