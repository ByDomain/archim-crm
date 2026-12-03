<?php

declare(strict_types=1);

namespace ArchIM\Crm;

use ArchIM\Crm\Event\InteractionAmended;
use ArchIM\Crm\Event\InteractionRecorded;
use ArchIM\Crm\Event\InteractionRetracted;
use ArchIM\Crm\Interaction\InteractionContent;
use ArchIM\Crm\Party\KnownParties;
use ArchIM\Crm\PublishedLanguage\Command\AmendInteraction;
use ArchIM\Crm\PublishedLanguage\Command\RecordInteraction;
use ArchIM\Crm\PublishedLanguage\Command\RetractInteraction;
use ArchIM\Crm\PublishedLanguage\Exception\InteractionNotAllowed;
use ArchIM\Crm\PublishedLanguage\InteractionGateway;
use ArchIM\Crm\PublishedLanguage\InteractionId;
use ArchIM\Crm\PublishedLanguage\PartyId;
use Ecotone\EventSourcing\Attribute\AggregateType;
use Ecotone\EventSourcing\Attribute\Stream;
use Ecotone\Messaging\Attribute\Parameter\Payload;
use Ecotone\Messaging\Attribute\Parameter\Reference;
use Ecotone\Modelling\Attribute\CommandHandler;
use Ecotone\Modelling\Attribute\EventSourcingAggregate;
use Ecotone\Modelling\Attribute\EventSourcingHandler;
use Ecotone\Modelling\Attribute\Identifier;
use Ecotone\Modelling\WithAggregateVersioning;

/**
 * Something that happened in the relationship with a party: a call, a meeting, an email, a note. About exactly one
 * party, whose timeline it is on, with other parties in roles (organizer, participant) on theirs. CRUD with history and
 * no contention: an interaction is a consistency unit only for "about a known party, the same one for good, not changed
 * once retracted". Party stays the only source of who the parties are; CRM refers to them by id (principle 7).
 */
#[EventSourcingAggregate]
#[Stream(self::STREAM)]
#[AggregateType(self::AGGREGATE_TYPE)]
final class Interaction
{
    use WithAggregateVersioning;

    public const string STREAM = 'crm_interaction';
    public const string AGGREGATE_TYPE = 'crm_interaction';

    #[Identifier]
    private InteractionId $interactionId;

    private PartyId $about;

    private bool $retracted = false;

    /** @return list<object> */
    #[CommandHandler(InteractionGateway::RECORD)]
    public static function record(#[Payload] RecordInteraction $command, #[Reference] KnownParties $parties): array
    {
        self::assertKnown($parties, $command->about, $command->content);

        return [new InteractionRecorded($command->interactionId, $command->about, $command->content, $command->recordedAt)];
    }

    /** @return list<object> */
    #[CommandHandler(InteractionGateway::AMEND)]
    public function amend(#[Payload] AmendInteraction $command, #[Reference] KnownParties $parties): array
    {
        $this->assertNotRetracted();
        self::assertKnown($parties, $this->about, $command->content);

        return [new InteractionAmended($this->interactionId, $this->about, $command->content, $command->amendedAt)];
    }

    /** @return list<object> */
    #[CommandHandler(InteractionGateway::RETRACT)]
    public function retract(#[Payload] RetractInteraction $command): array
    {
        if ($this->retracted) {
            return [];
        }

        return [new InteractionRetracted($this->interactionId, $this->about, $command->retractedAt)];
    }

    #[EventSourcingHandler]
    public function applyRecorded(InteractionRecorded $event): void
    {
        $this->interactionId = $event->interactionId;
        $this->about = $event->about;
    }

    #[EventSourcingHandler]
    public function applyRetracted(InteractionRetracted $event): void
    {
        $this->retracted = true;
    }

    private function assertNotRetracted(): void
    {
        if ($this->retracted) {
            throw new InteractionNotAllowed(\sprintf('Interaction %s is retracted', $this->interactionId));
        }
    }

    private static function assertKnown(KnownParties $parties, PartyId $about, InteractionContent $content): void
    {
        foreach ([$about, ...array_map(static fn($participant): PartyId => $participant->party, $content->participants)] as $party) {
            if (!$parties->isKnown($party)) {
                throw new InteractionNotAllowed(\sprintf('Party %s is not known to CRM', $party));
            }
        }
        foreach ($content->participants as $participant) {
            if ($participant->party->equals($about)) {
                throw new InteractionNotAllowed(\sprintf('Party %s is what the interaction is about, not a participant', $about));
            }
        }
    }
}
