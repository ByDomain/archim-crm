<?php

declare(strict_types=1);

namespace ArchIM\Crm\Opportunity;

use ArchIM\Crm\Vocabulary;

/** Why an opportunity was lost (`price`, `competitor`, `no-budget`, `no-decision`, …): CRM's vocabulary. */
final readonly class LossReason implements \Stringable
{
    private function __construct(public string $name) {}

    public static function of(string $name): self
    {
        Vocabulary::assertWord($name, 'reason of a loss');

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
