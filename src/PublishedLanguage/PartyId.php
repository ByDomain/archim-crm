<?php

declare(strict_types=1);

namespace ArchIM\Crm\PublishedLanguage;

use Ramsey\Uuid\Uuid;
use Ramsey\Uuid\UuidInterface;

/** A party as CRM refers to it: the id of Party's public events. CRM's own type; Party's classes are never used (module-conventions.md). */
final readonly class PartyId implements \Stringable
{
    public function __construct(public UuidInterface $value) {}

    public function __toString(): string
    {
        return $this->value->toString();
    }

    public static function ofString(string $value): self
    {
        return new self(Uuid::fromString($value));
    }

    public static function random(): self
    {
        return new self(Uuid::uuid4());
    }

    public function equals(self $other): bool
    {
        return $this->value->equals($other->value);
    }
}
