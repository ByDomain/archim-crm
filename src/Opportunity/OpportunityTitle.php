<?php

declare(strict_types=1);

namespace ArchIM\Crm\Opportunity;

use Assert\Assertion;

/**
 * The title of an opportunity: free text about the party, sealed with its key and erased with it (ADR 0011); read after
 * the erasure it is `erased`, with an empty title.
 */
final readonly class OpportunityTitle
{
    public function __construct(
        public string $title,
        public bool $erased = false,
    ) {
        if ($erased) {
            Assertion::same($title, '', 'An erased title is empty');
        } else {
            Assertion::notBlank(trim($title), 'An opportunity has a title');
        }
        Assertion::maxLength($title, 255, 'A title has at most 255 characters');
    }
}
