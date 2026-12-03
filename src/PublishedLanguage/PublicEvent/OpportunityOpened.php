<?php

declare(strict_types=1);

namespace ArchIM\Crm\PublishedLanguage\PublicEvent;

use ArchIM\Messaging\FactOfAggregate;
use ArchIM\Messaging\PublicEvent;

/**
 * The opportunity `id` with the party `party` opened in the open stage `stage` (won with `probability` percent, as
 * configured then), expected to close on `expectedCloseOn` (a calendar date) for `expectedValue`. Its title and next
 * step are free text about the party and stay in CRM.
 */
final readonly class OpportunityOpened implements PublicEvent
{
    use FactOfAggregate;

    public const string PUBLIC_NAME = 'public.crm.opportunity_opened';

    /** @param array{amount: string, currencyCode: string} $expectedValue */
    public function __construct(
        public string $id,
        public int $version,
        public string $party,
        public string $stage,
        public int $probability,
        public array $expectedValue,
        public string $expectedCloseOn,
    ) {}

    public static function publicName(): string
    {
        return self::PUBLIC_NAME;
    }
}
