<?php

declare(strict_types=1);

namespace ArchIM\Crm\Consent;

use Assert\Assertion;

/**
 * Where a consent comes from: its kind, plain, and a detail (which form, a reference to the recording, the signed
 * document), which is personal data of the person: sealed with the person's key and erased with it (ADR 0011); read after
 * the erasure, the source is `erased`, with an empty detail, and still says what kind of source it was.
 */
final readonly class ConsentSource
{
    public function __construct(
        public SourceKind $kind,
        public string $detail = '',
        public bool $erased = false,
    ) {
        Assertion::maxLength($detail, 1000, 'The detail of a source has at most 1000 characters');
        if ($erased) {
            Assertion::same($detail, '', 'An erased source has no detail');
        }
    }
}
