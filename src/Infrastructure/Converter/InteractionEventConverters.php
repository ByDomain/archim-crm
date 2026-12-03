<?php

declare(strict_types=1);

namespace ArchIM\Crm\Infrastructure\Converter;

use ArchIM\Crm\Event\InteractionAmended;
use ArchIM\Crm\Event\InteractionRecorded;
use ArchIM\Crm\Event\InteractionRetracted;
use ArchIM\Crm\Interaction\InteractionContent;
use ArchIM\Crm\Interaction\InteractionKind;
use ArchIM\Crm\Interaction\Participant;
use ArchIM\Crm\Interaction\ParticipantRole;
use ArchIM\Crm\PublishedLanguage\InteractionId;
use ArchIM\Crm\PublishedLanguage\PartyId;
use ArchIM\PersonalData\PersonalDataKeys;
use ArchIM\PersonalData\PersonalDataSeal;
use Ecotone\Messaging\Attribute\Converter;

/**
 * Hand-written converters of the events of the `crm_interaction` stream. The subject and the notes are sealed with the
 * key of the party the interaction is about (`PersonalDataSeal`, ADR 0011); once that key is forgotten the content
 * reads as erased (`InteractionContent::$erased`). Everything else (kind, moment, parties and roles) stays plain.
 */
final readonly class InteractionEventConverters
{
    private PersonalDataSeal $seal;

    public function __construct(PersonalDataKeys $keys)
    {
        $this->seal = new PersonalDataSeal($keys);
    }

    #[Converter]
    public function fromRecorded(InteractionRecorded $event): array
    {
        return ['interactionId' => (string) $event->interactionId, 'about' => (string) $event->about, ...$this->content($event->about, $event->content), 'recordedAt' => StoredValues::date($event->recordedAt)];
    }

    #[Converter]
    public function toRecorded(array $event): InteractionRecorded
    {
        $about = PartyId::ofString($event['about']);

        return new InteractionRecorded(InteractionId::ofString($event['interactionId']), $about, $this->toContent($about, $event), StoredValues::toDate($event['recordedAt']));
    }

    #[Converter]
    public function fromAmended(InteractionAmended $event): array
    {
        return ['interactionId' => (string) $event->interactionId, 'about' => (string) $event->about, ...$this->content($event->about, $event->content), 'amendedAt' => StoredValues::date($event->amendedAt)];
    }

    #[Converter]
    public function toAmended(array $event): InteractionAmended
    {
        $about = PartyId::ofString($event['about']);

        return new InteractionAmended(InteractionId::ofString($event['interactionId']), $about, $this->toContent($about, $event), StoredValues::toDate($event['amendedAt']));
    }

    #[Converter]
    public function fromRetracted(InteractionRetracted $event): array
    {
        return ['interactionId' => (string) $event->interactionId, 'about' => (string) $event->about, 'retractedAt' => StoredValues::date($event->retractedAt)];
    }

    #[Converter]
    public function toRetracted(array $event): InteractionRetracted
    {
        return new InteractionRetracted(InteractionId::ofString($event['interactionId']), PartyId::ofString($event['about']), StoredValues::toDate($event['retractedAt']));
    }

    /** @return array<string, mixed> */
    private function content(PartyId $about, InteractionContent $content): array
    {
        return [
            'kind' => (string) $content->kind,
            'occurredAt' => StoredValues::date($content->occurredAt),
            'participants' => array_map(static fn(Participant $participant): array => ['party' => (string) $participant->party, 'role' => $participant->role->value], $content->participants),
            'text' => $this->seal->seal($about, ['subject' => $content->subject, 'notes' => $content->notes]),
        ];
    }

    /** @param array<string, mixed> $event */
    private function toContent(PartyId $about, array $event): InteractionContent
    {
        $text = $this->seal->open($about, $event['text']);

        return new InteractionContent(
            InteractionKind::of($event['kind']),
            StoredValues::toDate($event['occurredAt']),
            array_map(static fn(array $participant): Participant => new Participant(PartyId::ofString($participant['party']), ParticipantRole::from($participant['role'])), $event['participants']),
            $text['subject'] ?? '',
            $text['notes'] ?? '',
            erased: $text === null,
        );
    }
}
