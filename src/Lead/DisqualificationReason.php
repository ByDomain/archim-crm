<?php

declare(strict_types=1);

namespace ArchIM\Crm\Lead;

use ArchIM\Crm\Vocabulary;

/** Why a lead was disqualified (`no-need`, `no-budget`, `unreachable`, `duplicate`, …): CRM's vocabulary. */
final readonly class DisqualificationReason implements \Stringable
{
    private function __construct(public string $name) {}

    public static function of(string $name): self
    {
        Vocabulary::assertWord($name, 'reason of a disqualification');

        return new self($name);
    }

    public function equals(self $other): bool
    {
        return $this->name === $other->name;
    }

    public function __toString(): string
    {
        return $this->name;
    }
}
