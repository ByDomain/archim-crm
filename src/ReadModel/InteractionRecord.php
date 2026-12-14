<?php

declare(strict_types=1);

namespace ArchIM\Crm\ReadModel;

/**
 * An interaction as it is now, retracted too: what it is about, its content and whether it was retracted. `subject` and
 * `notes` are null once the person it is about was erased.
 */
final readonly class InteractionRecord
{
    public function __construct(
        public TimelineEntry $interaction,
        public bool $retracted,
    ) {}
}
