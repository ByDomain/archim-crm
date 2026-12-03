<?php

declare(strict_types=1);

namespace ArchIM\Crm\PublishedLanguage;

use Ramsey\Uuid\Uuid;
use Ramsey\Uuid\UuidInterface;

/**
 * The identifier of a lead, CRM's own. The party a lead becomes when Party registers it and the opportunity its
 * conversion opens have identifiers derived from it (UUID v5), so that a conversion repeated by an answer delivered
 * twice meets the same party and the same opportunity.
 */
final readonly class LeadId implements \Stringable
{
    private const string NAMESPACE = 'b3a7c1d2-4e5f-5a6b-8c7d-9e0f1a2b3c4d';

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

    /** The party registered in Party when the lead is converted, and the key its prospect's data is sealed with. */
    public function partyItBecomes(): PartyId
    {
        return new PartyId(Uuid::uuid5(self::NAMESPACE, 'party|' . $this));
    }

    public function opportunityItOpens(): OpportunityId
    {
        return new OpportunityId(Uuid::uuid5(self::NAMESPACE, 'opportunity|' . $this));
    }

    public function equals(self $other): bool
    {
        return $this->value->equals($other->value);
    }
}
