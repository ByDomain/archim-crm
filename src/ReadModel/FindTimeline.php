<?php

declare(strict_types=1);

namespace ArchIM\Crm\ReadModel;

use ArchIM\Crm\PublishedLanguage\PartyId;
use Assert\Assertion;

/** The interactions `party` is about or took part in, latest first, up to `limit`, before `before` when given. */
final readonly class FindTimeline
{
    public function __construct(
        public PartyId $party,
        public int $limit = 50,
        public ?\DateTimeImmutable $before = null,
    ) {
        Assertion::range($limit, 1, 500, 'A timeline is read 1 to 500 interactions at a time');
    }
}
