<?php

declare(strict_types=1);

namespace ArchIM\Crm\Infrastructure\PublicEvent;

use ArchIM\Crm\CalendarDate;
use ArchIM\Crm\Event;
use ArchIM\Crm\Interaction\InteractionContent;
use ArchIM\Crm\Interaction\Participant;
use ArchIM\Crm\PublishedLanguage\PublicEvent;
use ArchIM\Messaging\SourceEvent;
use ArchIM\Quantity\Money\Money;
use Ecotone\Messaging\Attribute\Parameter\Reference;
use Ecotone\Modelling\Attribute\EventHandler;
use Ecotone\Modelling\EventBus;

/**
 * Translates CRM's private events into its public events (public-events.md), synchronously in the command transaction.
 * The subject and the notes of an interaction, the detail of a consent's source and the title and next step of an
 * opportunity are free text about a party and never leave CRM (ADR 0011).
 */
final class CrmPublicEventTranslator
{
    #[EventHandler(listenTo: Event\InteractionRecorded::NAME, endpointId: 'crm.public_event.interaction_recorded')]
    public function recorded(Event\InteractionRecorded $event, array $metadata, #[Reference] EventBus $eventBus): void
    {
        $source = SourceEvent::fromMetadata($metadata);
        $eventBus->publish(new PublicEvent\InteractionRecorded($source->aggregateId, $source->version, (string) $event->about, ...self::content($event->content)), metadata: $source->publicMetadata());
    }

    #[EventHandler(listenTo: Event\InteractionAmended::NAME, endpointId: 'crm.public_event.interaction_amended')]
    public function amended(Event\InteractionAmended $event, array $metadata, #[Reference] EventBus $eventBus): void
    {
        $source = SourceEvent::fromMetadata($metadata);
        $eventBus->publish(new PublicEvent\InteractionAmended($source->aggregateId, $source->version, (string) $event->about, ...self::content($event->content)), metadata: $source->publicMetadata());
    }

    #[EventHandler(listenTo: Event\InteractionRetracted::NAME, endpointId: 'crm.public_event.interaction_retracted')]
    public function retracted(Event\InteractionRetracted $event, array $metadata, #[Reference] EventBus $eventBus): void
    {
        $source = SourceEvent::fromMetadata($metadata);
        $eventBus->publish(new PublicEvent\InteractionRetracted($source->aggregateId, $source->version, (string) $event->about), metadata: $source->publicMetadata());
    }

    #[EventHandler(listenTo: Event\ConsentGiven::NAME, endpointId: 'crm.public_event.consent_given')]
    public function consentGiven(Event\ConsentGiven $event, array $metadata, #[Reference] EventBus $eventBus): void
    {
        $source = SourceEvent::fromMetadata($metadata);
        $terms = $event->terms;
        $eventBus->publish(new PublicEvent\ConsentGiven($source->aggregateId, $source->version, (string) $event->person, (string) $event->purpose, (string) $event->channel, $terms->legalBasis->value, $terms->validFrom, $terms->validUntil, (string) $terms->source->kind), metadata: $source->publicMetadata());
    }

    #[EventHandler(listenTo: Event\ConsentWithdrawn::NAME, endpointId: 'crm.public_event.consent_withdrawn')]
    public function consentWithdrawn(Event\ConsentWithdrawn $event, array $metadata, #[Reference] EventBus $eventBus): void
    {
        $source = SourceEvent::fromMetadata($metadata);
        $eventBus->publish(new PublicEvent\ConsentWithdrawn($source->aggregateId, $source->version, (string) $event->person, (string) $event->purpose, (string) $event->channel, $event->withdrawnAt), metadata: $source->publicMetadata());
    }

    #[EventHandler(listenTo: Event\OpportunityOpened::NAME, endpointId: 'crm.public_event.opportunity_opened')]
    public function opportunityOpened(Event\OpportunityOpened $event, array $metadata, #[Reference] EventBus $eventBus): void
    {
        $source = SourceEvent::fromMetadata($metadata);
        $eventBus->publish(new PublicEvent\OpportunityOpened($source->aggregateId, $source->version, (string) $event->party, (string) $event->stage->name, $event->stage->probability, self::money($event->plan->expectedValue), $event->plan->expectedCloseOn->format(CalendarDate::FORMAT)), metadata: $source->publicMetadata());
    }

    #[EventHandler(listenTo: Event\OpportunityMoved::NAME, endpointId: 'crm.public_event.opportunity_moved')]
    public function opportunityMoved(Event\OpportunityMoved $event, array $metadata, #[Reference] EventBus $eventBus): void
    {
        $source = SourceEvent::fromMetadata($metadata);
        $eventBus->publish(new PublicEvent\OpportunityMoved($source->aggregateId, $source->version, (string) $event->party, (string) $event->stage->name, $event->stage->probability), metadata: $source->publicMetadata());
    }

    #[EventHandler(listenTo: Event\OpportunityPlanRevised::NAME, endpointId: 'crm.public_event.opportunity_plan_revised')]
    public function opportunityPlanRevised(Event\OpportunityPlanRevised $event, array $metadata, #[Reference] EventBus $eventBus): void
    {
        $source = SourceEvent::fromMetadata($metadata);
        $eventBus->publish(new PublicEvent\OpportunityPlanRevised($source->aggregateId, $source->version, (string) $event->party, self::money($event->plan->expectedValue), $event->plan->expectedCloseOn->format(CalendarDate::FORMAT)), metadata: $source->publicMetadata());
    }

    #[EventHandler(listenTo: Event\LeadConverted::NAME, endpointId: 'crm.public_event.lead_converted')]
    public function leadConverted(Event\LeadConverted $event, array $metadata, #[Reference] EventBus $eventBus): void
    {
        $source = SourceEvent::fromMetadata($metadata);
        $eventBus->publish(new PublicEvent\LeadConverted($source->aggregateId, $source->version, (string) $event->party, $event->registered, (string) $event->opportunityId, $event->convertedAt), metadata: $source->publicMetadata());
    }

    #[EventHandler(listenTo: Event\OpportunityWon::NAME, endpointId: 'crm.public_event.opportunity_won')]
    public function opportunityWon(Event\OpportunityWon $event, array $metadata, #[Reference] EventBus $eventBus): void
    {
        $source = SourceEvent::fromMetadata($metadata);
        $eventBus->publish(new PublicEvent\OpportunityWon($source->aggregateId, $source->version, (string) $event->party, self::money($event->actualValue), $event->wonAt), metadata: $source->publicMetadata());
    }

    #[EventHandler(listenTo: Event\OpportunityLost::NAME, endpointId: 'crm.public_event.opportunity_lost')]
    public function opportunityLost(Event\OpportunityLost $event, array $metadata, #[Reference] EventBus $eventBus): void
    {
        $source = SourceEvent::fromMetadata($metadata);
        $eventBus->publish(new PublicEvent\OpportunityLost($source->aggregateId, $source->version, (string) $event->party, (string) $event->reason, $event->lostAt), metadata: $source->publicMetadata());
    }

    /** @return array{amount: string, currencyCode: string} */
    private static function money(Money $money): array
    {
        return ['amount' => $money->value(), 'currencyCode' => $money->currency()];
    }

    /** @return array{kind: string, occurredAt: \DateTimeImmutable, participants: list<array{party: string, role: string}>} */
    private static function content(InteractionContent $content): array
    {
        return [
            'kind' => (string) $content->kind,
            'occurredAt' => $content->occurredAt,
            'participants' => array_map(static fn(Participant $participant): array => ['party' => (string) $participant->party, 'role' => $participant->role->value], $content->participants),
        ];
    }
}
