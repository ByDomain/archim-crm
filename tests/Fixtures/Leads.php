<?php

declare(strict_types=1);

namespace ArchIM\Crm\Fixtures;

use ArchIM\Crm\Lead\ProposedOpportunity;
use ArchIM\Crm\Lead\Prospect;
use ArchIM\Crm\Opportunity\OpportunityTitle;
use ArchIM\Crm\Opportunity\StageName;
use ArchIM\Crm\PublishedLanguage\Command\CaptureLead;
use ArchIM\Crm\PublishedLanguage\Command\ConvertLead;
use ArchIM\Crm\PublishedLanguage\Command\QualifyLead;
use ArchIM\Crm\PublishedLanguage\Distributed\CrmReplies;
use ArchIM\Crm\PublishedLanguage\LeadGateway;
use ArchIM\Crm\PublishedLanguage\LeadId;
use ArchIM\Crm\PublishedLanguage\OpportunityId;
use ArchIM\Messaging\Reply\ReplyTo;
use Ecotone\Lite\Test\FlowTestSupport;
use Ecotone\Modelling\CommandBus;

final class Leads
{
    public const string AT = '2026-12-02T10:00:00+00:00';

    public static function capture(LeadId $lead, ?Prospect $prospect = null): CaptureLead
    {
        return new CaptureLead($lead, $prospect ?? Prospect::person('Ewa', 'Nowak'), new \DateTimeImmutable('2026-12-01T09:00:00+00:00'));
    }

    public static function proposed(string $title = 'Długopisy dla Ewy', string $stage = 'qualification', ?string $step = 'Wysłać ofertę'): ProposedOpportunity
    {
        return new ProposedOpportunity(new OpportunityTitle($title), StageName::of($stage), Opportunities::plan(step: $step));
    }

    /** Captured and qualified. */
    public static function qualified(LeadGateway $leads, LeadId $lead, ?Prospect $prospect = null): void
    {
        $leads->capture(self::capture($lead, $prospect));
        $leads->qualify(new QualifyLead($lead, new \DateTimeImmutable(self::AT)));
    }

    public static function convert(LeadId $lead, string $stage = 'qualification'): ConvertLead
    {
        return new ConvertLead($lead, self::proposed(stage: $stage), new \DateTimeImmutable(self::AT));
    }

    /**
     * Party's answer to the registration, as it arrives (`party.command_outcome`), or `$answer` as given.
     *
     * @param ?array<string, mixed> $answer
     */
    public static function answerRegistration(FlowTestSupport $ecotone, LeadId $lead, string $outcome = 'registered', ?string $reason = null, ?array $answer = null): void
    {
        $ecotone->getGateway(CommandBus::class)->sendWithRouting(
            CrmReplies::LEAD_PARTY_REGISTERED,
            $answer ?? ['command' => 'party.register_person', 'partyId' => (string) $lead->partyItBecomes(), 'outcome' => $outcome, 'reason' => $reason],
            metadata: [ReplyTo::targetHeader('leadId') => (string) $lead],
        );
    }

    /** Party's answer to making the party of a won opportunity a client. */
    public static function answerClientRole(FlowTestSupport $ecotone, OpportunityId $opportunity, string $outcome, ?string $reason = null): void
    {
        $ecotone->getGateway(CommandBus::class)->sendWithRouting(
            CrmReplies::OPPORTUNITY_CLIENT_ROLE,
            ['command' => 'party.add_role', 'partyId' => '6c1e8f2a-7b3d-4c9e-a1f5-2d8b4e6a0c3f', 'outcome' => $outcome, 'reason' => $reason],
            metadata: [ReplyTo::targetHeader('opportunityId') => (string) $opportunity],
        );
    }
}
