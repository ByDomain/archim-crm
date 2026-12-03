<?php

declare(strict_types=1);

namespace ArchIM\Crm\Consent;

use Assert\Assertion;

/**
 * On which legal basis, from when to when (UTC; open-ended without `validUntil`) and from which source a person allows
 * communication for a purpose through a channel. In force from `validFrom`, included, until `validUntil`, excluded: at
 * `validUntil` the consent no longer applies.
 */
final readonly class ConsentTerms
{
    public function __construct(
        public LegalBasis $legalBasis,
        public \DateTimeImmutable $validFrom,
        public ?\DateTimeImmutable $validUntil,
        public ConsentSource $source,
    ) {
        Assertion::same($validFrom->getOffset(), 0, 'A consent is valid from a moment in UTC');
        if ($validUntil !== null) {
            Assertion::same($validUntil->getOffset(), 0, 'A consent is valid until a moment in UTC');
            Assertion::true($validUntil > $validFrom, 'A consent is valid until a moment after it is valid from');
        }
    }

    /** The same terms, given again: nothing new to record. */
    public function equals(self $other): bool
    {
        return $this->legalBasis === $other->legalBasis
            && $this->validFrom == $other->validFrom
            && $this->validUntil == $other->validUntil
            && (string) $this->source->kind === (string) $other->source->kind
            && $this->source->detail === $other->source->detail
            && $this->source->erased === $other->source->erased;
    }
}
