<?php

declare(strict_types=1);

namespace ArchIM\Crm\PublishedLanguage\PublicEvent;

use ArchIM\Messaging\FactOfAggregate;
use ArchIM\Messaging\PublicEvent;

/**
 * The opportunity `id` with `party` was won at `wonAt` for `actualValue`. Final.
 */
final readonly class OpportunityWon implements PublicEvent
{
    use FactOfAggregate;

    public const string PUBLIC_NAME = 'public.crm.opportunity_won';

    /** @param array{amount: string, currencyCode: string} $actualValue */
    public function __construct(
        public string $id,
        public int $version,
        public string $party,
        public array $actualValue,
        public \DateTimeImmutable $wonAt,
    ) {}

    public static function publicName(): string
    {
        return self::PUBLIC_NAME;
    }
}
