<?php

declare(strict_types=1);

namespace ArchIM\Crm\Infrastructure\Converter;

use ArchIM\Crm\Event\InteractionLinked;
use ArchIM\Crm\Event\OpportunityClientRoleAdded;
use ArchIM\Crm\Event\OpportunityClientRoleRefused;
use ArchIM\Crm\Event\OpportunityLost;
use ArchIM\Crm\Event\OpportunityMoved;
use ArchIM\Crm\Event\OpportunityOpened;
use ArchIM\Crm\Event\OpportunityPlanRevised;
use ArchIM\Crm\Event\OpportunityWon;
use ArchIM\Crm\Opportunity\LossReason;
use ArchIM\Crm\Opportunity\PipelineStage;
use ArchIM\Crm\Opportunity\StageName;
use ArchIM\Crm\PublishedLanguage\InteractionId;
use ArchIM\Crm\PublishedLanguage\OpportunityId;
use ArchIM\Crm\PublishedLanguage\PartyId;
use ArchIM\PersonalData\PersonalDataKeys;
use ArchIM\PersonalData\PersonalDataSeal;
use ArchIM\Quantity\Money\Money;
use Ecotone\Messaging\Attribute\Converter;

/**
 * Hand-written converters of the events of the `crm_opportunity` stream. The title and the description of the next
 * step are free text about the party, sealed with its key (ADR 0011); once it is forgotten the title reads as erased
 * and a next step reads as erased, keeping its day. Stages, values and days stay plain: they are the forecast.
 */
final readonly class OpportunityEventConverters
{
    private SealedOpportunityText $text;

    public function __construct(PersonalDataKeys $keys)
    {
        $this->text = new SealedOpportunityText(new PersonalDataSeal($keys));
    }

    #[Converter]
    public function fromOpened(OpportunityOpened $event): array
    {
        return [...self::of($event->opportunityId, $event->party), 'title' => $this->text->fromTitle($event->party, $event->title), 'stage' => self::fromStage($event->stage), 'plan' => $this->text->fromPlan($event->party, $event->plan), 'openedAt' => StoredValues::date($event->openedAt)];
    }

    #[Converter]
    public function toOpened(array $event): OpportunityOpened
    {
        $party = PartyId::ofString($event['party']);

        return new OpportunityOpened(OpportunityId::ofString($event['opportunityId']), $party, $this->text->toTitle($party, $event['title']), self::toStage($event['stage']), $this->text->toPlan($party, $event['plan']), StoredValues::toDate($event['openedAt']));
    }

    #[Converter]
    public function fromMoved(OpportunityMoved $event): array
    {
        return [...self::of($event->opportunityId, $event->party), 'stage' => self::fromStage($event->stage), 'movedAt' => StoredValues::date($event->movedAt)];
    }

    #[Converter]
    public function toMoved(array $event): OpportunityMoved
    {
        return new OpportunityMoved(OpportunityId::ofString($event['opportunityId']), PartyId::ofString($event['party']), self::toStage($event['stage']), StoredValues::toDate($event['movedAt']));
    }

    #[Converter]
    public function fromPlanRevised(OpportunityPlanRevised $event): array
    {
        return [...self::of($event->opportunityId, $event->party), 'plan' => $this->text->fromPlan($event->party, $event->plan), 'revisedAt' => StoredValues::date($event->revisedAt)];
    }

    #[Converter]
    public function toPlanRevised(array $event): OpportunityPlanRevised
    {
        $party = PartyId::ofString($event['party']);

        return new OpportunityPlanRevised(OpportunityId::ofString($event['opportunityId']), $party, $this->text->toPlan($party, $event['plan']), StoredValues::toDate($event['revisedAt']));
    }

    #[Converter]
    public function fromInteractionLinked(InteractionLinked $event): array
    {
        return [...self::of($event->opportunityId, $event->party), 'interactionId' => (string) $event->interactionId, 'linkedAt' => StoredValues::date($event->linkedAt)];
    }

    #[Converter]
    public function toInteractionLinked(array $event): InteractionLinked
    {
        return new InteractionLinked(OpportunityId::ofString($event['opportunityId']), PartyId::ofString($event['party']), InteractionId::ofString($event['interactionId']), StoredValues::toDate($event['linkedAt']));
    }

    #[Converter]
    public function fromWon(OpportunityWon $event): array
    {
        return [...self::of($event->opportunityId, $event->party), 'actualValue' => $event->actualValue->toArray(), 'wonAt' => StoredValues::date($event->wonAt)];
    }

    #[Converter]
    public function toWon(array $event): OpportunityWon
    {
        return new OpportunityWon(OpportunityId::ofString($event['opportunityId']), PartyId::ofString($event['party']), Money::fromArray($event['actualValue']), StoredValues::toDate($event['wonAt']));
    }

    #[Converter]
    public function fromLost(OpportunityLost $event): array
    {
        return [...self::of($event->opportunityId, $event->party), 'reason' => (string) $event->reason, 'lostAt' => StoredValues::date($event->lostAt)];
    }

    #[Converter]
    public function toLost(array $event): OpportunityLost
    {
        return new OpportunityLost(OpportunityId::ofString($event['opportunityId']), PartyId::ofString($event['party']), LossReason::of($event['reason']), StoredValues::toDate($event['lostAt']));
    }

    #[Converter]
    public function fromClientRoleAdded(OpportunityClientRoleAdded $event): array
    {
        return self::of($event->opportunityId, $event->party);
    }

    #[Converter]
    public function toClientRoleAdded(array $event): OpportunityClientRoleAdded
    {
        return new OpportunityClientRoleAdded(OpportunityId::ofString($event['opportunityId']), PartyId::ofString($event['party']));
    }

    #[Converter]
    public function fromClientRoleRefused(OpportunityClientRoleRefused $event): array
    {
        return [...self::of($event->opportunityId, $event->party), 'reason' => $event->reason];
    }

    #[Converter]
    public function toClientRoleRefused(array $event): OpportunityClientRoleRefused
    {
        return new OpportunityClientRoleRefused(OpportunityId::ofString($event['opportunityId']), PartyId::ofString($event['party']), $event['reason']);
    }

    /** @return array<string, string> */
    private static function of(OpportunityId $opportunity, PartyId $party): array
    {
        return ['opportunityId' => (string) $opportunity, 'party' => (string) $party];
    }

    /** @return array{name: string, probability: int} */
    private static function fromStage(PipelineStage $stage): array
    {
        return ['name' => (string) $stage->name, 'probability' => $stage->probability];
    }

    /** @param array{name: string, probability: int} $stage */
    private static function toStage(array $stage): PipelineStage
    {
        return new PipelineStage(StageName::of($stage['name']), $stage['probability']);
    }
}
