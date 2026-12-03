<?php

declare(strict_types=1);

namespace ArchIM\Crm;

use Assert\Assertion;

/**
 * A word of one of CRM's vocabularies configured per customer (kinds of interactions, purposes and channels of
 * consents, kinds of sources): lowercase words joined by hyphens, at most 64 characters.
 *
 * @internal
 */
final class Vocabulary
{
    public static function assertWord(string $word, string $of): void
    {
        Assertion::maxLength($word, 64, \sprintf('A %s has at most 64 characters', $of));
        Assertion::regex($word, '/^[a-z][a-z0-9]*(?:-[a-z0-9]+)*$/', \sprintf('"%s" is not a %s: lowercase words joined by hyphens', $word, $of));
    }
}
