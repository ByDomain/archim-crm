<?php

declare(strict_types=1);

namespace ArchIM\Crm\PublishedLanguage\PublicEvent;

use ArchIM\Messaging\FactOfAggregate;
use ArchIM\Messaging\PublicEvent;

/**
 * The lead `id` was converted at `convertedAt` into `party`, registered by Party for it or known before
 * (`registered`), and opened the opportunity `opportunity`. Final. Never the prospect's data.
 */
final readonly class LeadConverted implements PublicEvent
{
    use FactOfAggregate;

    public const string PUBLIC_NAME = 'public.crm.lead_converted';

    public function __construct(
        public string $id,
        public int $version,
        public string $party,
        public bool $registered,
        public string $opportunity,
        public \DateTimeImmutable $convertedAt,
    ) {}

    public static function publicName(): string
    {
        return self::PUBLIC_NAME;
    }
}
