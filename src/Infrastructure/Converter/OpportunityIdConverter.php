<?php

declare(strict_types=1);

namespace ArchIM\Crm\Infrastructure\Converter;

use ArchIM\Crm\PublishedLanguage\OpportunityId;
use Ecotone\Messaging\Attribute\Converter;

/** The opportunity's aggregate identifier in the event store metadata (`_aggregate_id`). */
final class OpportunityIdConverter
{
    #[Converter]
    public function convertTo(string|\Stringable $value): OpportunityId
    {
        return OpportunityId::ofString((string) $value);
    }

    #[Converter]
    public function convertFrom(OpportunityId $id): string
    {
        return (string) $id;
    }
}
