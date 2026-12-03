<?php

declare(strict_types=1);

namespace ArchIM\Crm\Infrastructure\Converter;

use ArchIM\Crm\Event\LeadConversionRequested;
use ArchIM\Crm\Event\OpportunityWon;
use Ecotone\Messaging\Attribute\MediaTypeConverter;
use Ecotone\Messaging\Conversion\Converter;
use Ecotone\Messaging\Conversion\MediaType;
use Ecotone\Messaging\Handler\Type;

/**
 * The events crossing `crm.party_commands` as JSON, through their own converters, so that the prospect's names and the
 * opportunity's text stay sealed while they wait there (ADR 0011). Ecotone's default PHP serialization would store
 * them in plain text, and it does not chain an event's `#[Converter]` to JSON by itself.
 */
#[MediaTypeConverter]
final readonly class PartyCommandsChannelConverter implements Converter
{
    public function __construct(
        private LeadEventConverters $leads,
        private OpportunityEventConverters $opportunities,
    ) {}

    public function convert($source, Type $sourceType, MediaType $sourceMediaType, Type $targetType, MediaType $targetMediaType)
    {
        if ($sourceMediaType->isCompatibleWith(MediaType::createApplicationJson())) {
            $stored = json_decode((string) $source, true, flags: \JSON_THROW_ON_ERROR);

            return match ($targetType->getTypeHint()) {
                LeadConversionRequested::class => $this->leads->toConversionRequested($stored),
                OpportunityWon::class => $this->opportunities->toWon($stored),
                default => throw new \InvalidArgumentException('Not carried on crm.party_commands: ' . $targetType->toString()),
            };
        }

        return json_encode(match (true) {
            $source instanceof LeadConversionRequested => $this->leads->fromConversionRequested($source),
            $source instanceof OpportunityWon => $this->opportunities->fromWon($source),
            default => throw new \InvalidArgumentException('Not carried on crm.party_commands: ' . get_debug_type($source)),
        }, \JSON_THROW_ON_ERROR);
    }

    public function matches(Type $sourceType, MediaType $sourceMediaType, Type $targetType, MediaType $targetMediaType): bool
    {
        $json = MediaType::createApplicationJson();
        $php = MediaType::createApplicationXPHP();

        return ($sourceMediaType->isCompatibleWith($php) && self::carried($sourceType) && $targetMediaType->isCompatibleWith($json))
            || ($sourceMediaType->isCompatibleWith($json) && $targetMediaType->isCompatibleWith($php) && self::carried($targetType));
    }

    private static function carried(Type $type): bool
    {
        return \in_array($type->getTypeHint(), [LeadConversionRequested::class, OpportunityWon::class], true);
    }
}
