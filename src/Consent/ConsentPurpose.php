<?php

declare(strict_types=1);

namespace ArchIM\Crm\Consent;

use ArchIM\Crm\Vocabulary;

/** What a person consents to (`newsletter`, `offers`, `surveys`, …): CRM's vocabulary, configured per customer. */
final readonly class ConsentPurpose implements \Stringable
{
    private function __construct(public string $name) {}

    public static function of(string $name): self
    {
        Vocabulary::assertWord($name, 'purpose of consent');

        return new self($name);
    }

    public function __toString(): string
    {
        return $this->name;
    }
}
