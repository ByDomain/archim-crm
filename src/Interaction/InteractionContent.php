<?php

declare(strict_types=1);

namespace ArchIM\Crm\Interaction;

use Assert\Assertion;

/**
 * What an interaction was, apart from whom it is about: its kind, the moment it happened (UTC), the other parties in
 * their roles, and a subject and notes. The subject and the notes are personal data of the party the interaction is
 * about: they are sealed with its key in the event store and erased with it (ADR 0011); read after the erasure, the
 * content is `erased`, with an empty subject and notes.
 */
final readonly class InteractionContent
{
    /** @var list<Participant> */
    public array $participants;

    /** @param list<Participant> $participants each party once */
    public function __construct(
        public InteractionKind $kind,
        public \DateTimeImmutable $occurredAt,
        array $participants,
        public string $subject,
        public string $notes = '',
        public bool $erased = false,
    ) {
        Assertion::same($occurredAt->getOffset(), 0, 'An interaction happened at a moment in UTC');
        if ($erased) {
            Assertion::same([$subject, $notes], ['', ''], 'An erased interaction has no subject or notes');
        } else {
            Assertion::notBlank(trim($subject), 'An interaction has a subject');
        }
        Assertion::maxLength($subject, 255, 'A subject has at most 255 characters');
        $parties = array_map(static fn(Participant $participant): string => (string) $participant->party, $participants);
        Assertion::same(\count($parties), \count(array_unique($parties)), 'A party takes part in an interaction once');
        usort($participants, static fn(Participant $a, Participant $b): int => strcmp((string) $a->party, (string) $b->party));
        $this->participants = $participants;
    }
}
