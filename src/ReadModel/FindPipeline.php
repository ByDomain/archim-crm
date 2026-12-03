<?php

declare(strict_types=1);

namespace ArchIM\Crm\ReadModel;

use ArchIM\Crm\PublishedLanguage\PartyId;

/** The open opportunities, of one party when given, by the day they are expected to close. */
final readonly class FindPipeline
{
    public function __construct(public ?PartyId $party = null) {}
}
