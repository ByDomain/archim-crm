<?php

declare(strict_types=1);

namespace ArchIM\Crm\ReadModel;

use ArchIM\Crm\Lead\LeadStatus;
use ArchIM\Crm\PublishedLanguage\LeadId;
use ArchIM\Crm\PublishedLanguage\OpportunityId;
use ArchIM\Crm\PublishedLanguage\PartyId;

/**
 * A lead as it is now. `kind` is `person` (with `firstName` and `lastName`) or `organization` (with `name`); the names
 * are null once its personal data was erased, it was converted to a party CRM knew, or the party it became was erased.
 * `conversionRefusal` is Party's reason when it last refused to register it; `party` and `opportunity` are set once
 * converted.
 */
final readonly class LeadRecord
{
    public function __construct(
        public LeadId $leadId,
        public string $kind,
        public ?string $firstName,
        public ?string $lastName,
        public ?string $name,
        public LeadStatus $status,
        public ?string $disqualificationReason,
        public ?string $conversionRefusal,
        public ?PartyId $party,
        public ?OpportunityId $opportunity,
        public \DateTimeImmutable $capturedAt,
        public ?\DateTimeImmutable $convertedAt,
    ) {}
}
