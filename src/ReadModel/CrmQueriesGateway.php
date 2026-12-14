<?php

declare(strict_types=1);

namespace ArchIM\Crm\ReadModel;

use ArchIM\Crm\PublishedLanguage\InteractionId;
use ArchIM\Crm\PublishedLanguage\LeadId;
use ArchIM\Crm\PublishedLanguage\OpportunityId;
use ArchIM\Crm\PublishedLanguage\PartyId;
use Ecotone\Dbal\DbalTransaction\DbalTransaction;
use Ecotone\Messaging\Attribute\BusinessMethod;
use Ecotone\Messaging\Attribute\Parameter\Payload;

/**
 * The read side of CRM, answered by `Infrastructure\ReadModel\DbalCrmQueries` from its read models. Used by CRM's own
 * HTTP API; other modules keep their own projections of CRM's public events.
 */
#[DbalTransaction]
interface CrmQueriesGateway
{
    public const string TIMELINE = 'crm.read.timeline';
    public const string INTERACTION = 'crm.read.interaction';
    public const string CONSENT_IN_FORCE = 'crm.read.consent_in_force';
    public const string CONSENTS = 'crm.read.consents';
    public const string OPPORTUNITY = 'crm.read.opportunity';
    public const string PIPELINE = 'crm.read.pipeline';
    public const string FORECAST = 'crm.read.forecast';
    public const string FORECAST_ACCURACY = 'crm.read.forecast_accuracy';
    public const string LEAD = 'crm.read.lead';
    public const string LEADS = 'crm.read.leads';

    /** @return list<TimelineEntry> latest first; retracted interactions are not on it */
    #[BusinessMethod(self::TIMELINE)]
    public function timeline(#[Payload] FindTimeline $query): array;

    /** The interaction, retracted too, or null when none was recorded under its id. */
    #[BusinessMethod(self::INTERACTION)]
    public function interaction(#[Payload] InteractionId $interaction): ?InteractionRecord;

    /** The grant in force at the moment, or null when communication is not allowed. */
    #[BusinessMethod(self::CONSENT_IN_FORCE)]
    public function consentInForce(#[Payload] MayCommunicate $query): ?ConsentGrant;

    /**
     * Every grant of the person's consents, the whole history, by purpose, channel and when given.
     *
     * @return list<ConsentGrant>
     */
    #[BusinessMethod(self::CONSENTS)]
    public function consentsOf(#[Payload] PartyId $person): array;

    #[BusinessMethod(self::OPPORTUNITY)]
    public function opportunity(#[Payload] OpportunityId $opportunity): ?OpportunityRecord;

    /** @return list<OpportunityRecord> open, by the day they are expected to close */
    #[BusinessMethod(self::PIPELINE)]
    public function pipeline(#[Payload] FindPipeline $query): array;

    /** @return list<ForecastLine> one per currency */
    #[BusinessMethod(self::FORECAST)]
    public function forecast(#[Payload] Forecast $query): array;

    /**
     * The opportunities closed from `from` to `until` (days included), each against its plans.
     *
     * @return list<ForecastAccuracy>
     */
    #[BusinessMethod(self::FORECAST_ACCURACY)]
    public function forecastAccuracy(#[Payload] Forecast $query): array;

    #[BusinessMethod(self::LEAD)]
    public function lead(#[Payload] LeadId $lead): ?LeadRecord;

    /** @return list<LeadRecord> by the moment they were captured */
    #[BusinessMethod(self::LEADS)]
    public function leads(#[Payload] FindLeads $query): array;
}
