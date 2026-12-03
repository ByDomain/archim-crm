<?php

declare(strict_types=1);

namespace ArchIM\Crm\PublishedLanguage;

use ArchIM\Crm\Consent\ConsentChannel;
use ArchIM\Crm\Consent\ConsentPurpose;
use Ramsey\Uuid\Uuid;
use Ramsey\Uuid\UuidInterface;

/**
 * A consent: of one person, for one purpose, through one channel. Derived from the three (UUID v5), so that a consent
 * given again or withdrawn is found without a lookup, and two writers giving the same consent meet in one stream.
 */
final readonly class ConsentId implements \Stringable
{
    private const string NAMESPACE = '6f1d2c3b-8a4e-5f70-9b1c-2d3e4f5a6b7c';

    public function __construct(public UuidInterface $value) {}

    public static function of(PartyId $person, ConsentPurpose $purpose, ConsentChannel $channel): self
    {
        return new self(Uuid::uuid5(self::NAMESPACE, \sprintf('%s|%s|%s', $person, $purpose, $channel)));
    }

    public static function ofString(string $value): self
    {
        return new self(Uuid::fromString($value));
    }

    public function __toString(): string
    {
        return $this->value->toString();
    }
}
