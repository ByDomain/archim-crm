<?php

declare(strict_types=1);

namespace ArchIM\Crm;

use ArchIM\Crm\Consent\ConsentChannel;
use ArchIM\Crm\Consent\ConsentPurpose;
use ArchIM\Crm\Consent\ConsentTerms;
use ArchIM\Crm\Event\ConsentGiven;
use ArchIM\Crm\Event\ConsentWithdrawn;
use ArchIM\Crm\Party\KnownParties;
use ArchIM\Crm\PublishedLanguage\Command\GiveConsent;
use ArchIM\Crm\PublishedLanguage\Command\WithdrawConsent;
use ArchIM\Crm\PublishedLanguage\ConsentGateway;
use ArchIM\Crm\PublishedLanguage\ConsentId;
use ArchIM\Crm\PublishedLanguage\Exception\ConsentNotAllowed;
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
 * The consent of one person for one purpose through one channel, with its whole history: given, given again with other
 * terms, withdrawn, given again. The history is a legal requirement, so nothing is ever removed; a withdrawal is a new
 * entry. A command for a consent not given yet creates it (the factory); for one given, it acts on it (the action),
 * under one route.
 *
 * The history is never rewritten: terms given again apply from no earlier than the terms they replace and the last
 * withdrawal (a withdrawal does not work backwards, GDPR article 7(3)). Only the first terms may start before they are
 * recorded, for consents brought over from paper.
 */
#[EventSourcingAggregate]
#[Stream(self::STREAM)]
#[AggregateType(self::AGGREGATE_TYPE)]
final class Consent
{
    use WithAggregateVersioning;

    public const string STREAM = 'crm_consent';
    public const string AGGREGATE_TYPE = 'crm_consent';

    #[Identifier]
    private ConsentId $consentId;

    private PartyId $person;

    private ConsentPurpose $purpose;

    private ConsentChannel $channel;

    /** The terms in force; null once withdrawn. */
    private ?ConsentTerms $terms = null;

    /** No terms given again may start before it: the start of the last terms or the last withdrawal. */
    private \DateTimeImmutable $historySince;

    /** @return list<object> */
    #[CommandHandler(ConsentGateway::GIVE)]
    public static function giveFirst(#[Payload] GiveConsent $command, #[Reference] KnownParties $parties): array
    {
        if (!$parties->isPerson($command->person)) {
            throw new ConsentNotAllowed(\sprintf('Party %s is not a person known to CRM', $command->person));
        }

        return [new ConsentGiven($command->consentId, $command->person, $command->purpose, $command->channel, $command->terms, $command->givenAt)];
    }

    /** @return list<object> */
    #[CommandHandler(ConsentGateway::GIVE)]
    public function give(#[Payload] GiveConsent $command): array
    {
        if ($this->terms !== null && $this->terms->equals($command->terms)) {
            return [];
        }
        if ($command->terms->validFrom < $this->historySince) {
            throw new ConsentNotAllowed(\sprintf('Consent %s cannot be given from %s: its history since %s is not rewritten', $this->consentId, $command->terms->validFrom->format(\DATE_ATOM), $this->historySince->format(\DATE_ATOM)));
        }

        return [new ConsentGiven($this->consentId, $this->person, $this->purpose, $this->channel, $command->terms, $command->givenAt)];
    }

    /** @return list<object> */
    #[CommandHandler(ConsentGateway::WITHDRAW)]
    public static function withdrawNeverGiven(#[Payload] WithdrawConsent $command): array
    {
        throw new ConsentNotAllowed(\sprintf('Consent of %s for %s through %s was never given', $command->person, $command->purpose, $command->channel));
    }

    /** @return list<object> */
    #[CommandHandler(ConsentGateway::WITHDRAW)]
    public function withdraw(#[Payload] WithdrawConsent $command): array
    {
        if ($this->terms === null) {
            return [];
        }

        return [new ConsentWithdrawn($this->consentId, $this->person, $this->purpose, $this->channel, $command->withdrawnAt)];
    }

    #[EventSourcingHandler]
    public function applyGiven(ConsentGiven $event): void
    {
        $this->consentId = $event->consentId;
        $this->person = $event->person;
        $this->purpose = $event->purpose;
        $this->channel = $event->channel;
        $this->terms = $event->terms;
        $this->historySince = $event->terms->validFrom;
    }

    #[EventSourcingHandler]
    public function applyWithdrawn(ConsentWithdrawn $event): void
    {
        $this->terms = null;
        $this->historySince = max($this->historySince, $event->withdrawnAt);
    }
}
