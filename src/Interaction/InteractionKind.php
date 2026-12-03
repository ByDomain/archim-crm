<?php

declare(strict_types=1);

namespace ArchIM\Crm\Interaction;

use ArchIM\Crm\Vocabulary;

/** What happened (`call`, `meeting`, `email`, `note`, `visit`, …): CRM's own vocabulary, configured per customer. */
final readonly class InteractionKind implements \Stringable
{
    private function __construct(public string $name) {}

    public static function of(string $name): self
    {
        Vocabulary::assertWord($name, 'kind of interaction');

        return new self($name);
    }

    public function __toString(): string
    {
        return $this->name;
    }
}
