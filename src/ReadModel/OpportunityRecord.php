<?php

declare(strict_types=1);

namespace ArchIM\Crm\ReadModel;

use ArchIM\Crm\PublishedLanguage\OpportunityId;
use ArchIM\Crm\PublishedLanguage\PartyId;

/**
 * An opportunity as it is now. `title` and `nextStep` are null once the person it is with was erased. `status` is
 * `open`, `won` or `lost`; amounts are decimal strings in their currency, days are `Y-m-d`.
 */
final readonly class OpportunityRecord
{
    /**
     * @param list<string> $interactions the interactions linked to it
     * @param ?string $clientRole once won, Party's answer to making its party a client: `added` or `refused` (with
     *                            `clientRoleRefusal`); null until it answers
     */
    public function __construct(
        public OpportunityId $opportunityId,
        public PartyId $party,
        public ?string $title,
        public string $stage,
        public int $probability,
        public string $expectedAmount,
        public string $expectedCurrency,
        public string $expectedCloseOn,
        public ?string $nextStep,
        public ?string $nextStepDueOn,
        public string $status,
        public ?string $actualAmount,
        public ?string $actualCurrency,
        public ?string $lossReason,
        public array $interactions,
        public ?string $clientRole = null,
        public ?string $clientRoleRefusal = null,
    ) {}
}
