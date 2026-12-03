<?php

declare(strict_types=1);

namespace ArchIM\Crm\Fixtures;

/**
 * A consumer of CRM's public events in another deployment (a reporting module, later): it knows only the public names
 * and the JSON payloads, counts the interactions with each party and knows whom it may send a newsletter, following
 * versions rather than the order of delivery.
 */
final class TeamStandIn
{
    /** @var array<string, array{version: int, about: string, kind: string, retracted: bool}> */
    public array $interactions = [];

    /** @var array<string, array{version: int, party: string, purpose: string, channel: string, given: bool}> */
    public array $consents = [];

    /** @var array<string, array{version: int, party: string, status: string, expected: string, currency: string}> */
    public array $opportunities = [];

    /** @var array<string, array{party: string, opportunity: string}> the leads converted, by lead */
    public array $converted = [];

    /** @param array<string, mixed> $payload */
    public function receive(string $publicName, array $payload): void
    {
        if ($publicName === 'public.crm.lead_converted') {
            $this->converted[$payload['id']] = ['party' => $payload['party'], 'opportunity' => $payload['opportunity']];

            return;
        }
        if (str_starts_with($publicName, 'public.crm.opportunity_')) {
            $this->receiveOpportunity($publicName, $payload);

            return;
        }
        if (str_starts_with($publicName, 'public.crm.consent_')) {
            $this->receiveConsent($publicName, $payload);

            return;
        }
        $known = $this->interactions[$payload['id']] ?? null;
        if ($known !== null && $known['version'] >= $payload['version']) {
            return;
        }
        $this->interactions[$payload['id']] = match ($publicName) {
            'public.crm.interaction_recorded', 'public.crm.interaction_amended' => ['version' => $payload['version'], 'about' => $payload['about'], 'kind' => $payload['kind'], 'retracted' => false],
            'public.crm.interaction_retracted' => ['version' => $payload['version'], 'about' => $payload['about'], 'kind' => $known['kind'] ?? '', 'retracted' => true],
            default => throw new \InvalidArgumentException('Not followed: ' . $publicName),
        };
    }

    /** @return list<string> the parties whose consent for the purpose through the channel is given, as last heard */
    public function given(string $purpose, string $channel): array
    {
        $given = [];
        foreach ($this->consents as $consent) {
            if ($consent['given'] && $consent['purpose'] === $purpose && $consent['channel'] === $channel) {
                $given[] = $consent['party'];
            }
        }

        return $given;
    }

    /** @return array<string, string> currency => the value of the opportunities won, as last heard */
    public function won(): array
    {
        $won = [];
        foreach ($this->opportunities as $opportunity) {
            if ($opportunity['status'] === 'won') {
                $won[$opportunity['currency']] = bcadd($won[$opportunity['currency']] ?? '0', $opportunity['expected'], 2);
            }
        }

        return $won;
    }

    /**
     * Each event of an opportunity carries what changed; a consumer following versions keeps the newest of each part.
     * Events delivered out of order may arrive after a later one: then only what they alone carry is applied.
     *
     * @param array<string, mixed> $payload
     */
    private function receiveOpportunity(string $publicName, array $payload): void
    {
        $known = $this->opportunities[$payload['id']] ?? ['version' => 0, 'party' => $payload['party'], 'status' => 'open', 'expected' => '0', 'currency' => ''];
        $newer = $payload['version'] > $known['version'];
        $next = match ($publicName) {
            'public.crm.opportunity_opened', 'public.crm.opportunity_plan_revised' => $newer && $known['status'] === 'open' ? ['expected' => $payload['expectedValue']['amount'], 'currency' => $payload['expectedValue']['currencyCode']] : [],
            'public.crm.opportunity_moved' => [],
            'public.crm.opportunity_won' => ['status' => 'won', 'expected' => $payload['actualValue']['amount'], 'currency' => $payload['actualValue']['currencyCode']],
            'public.crm.opportunity_lost' => ['status' => 'lost'],
            default => throw new \InvalidArgumentException('Not followed: ' . $publicName),
        };
        $this->opportunities[$payload['id']] = ['version' => max($known['version'], $payload['version'])] + $next + $known;
    }

    /** @param array<string, mixed> $payload */
    private function receiveConsent(string $publicName, array $payload): void
    {
        $known = $this->consents[$payload['id']] ?? null;
        if ($known !== null && $known['version'] >= $payload['version']) {
            return;
        }
        $this->consents[$payload['id']] = ['version' => $payload['version'], 'party' => $payload['party'], 'purpose' => $payload['purpose'], 'channel' => $payload['channel'], 'given' => match ($publicName) {
            'public.crm.consent_given' => true,
            'public.crm.consent_withdrawn' => false,
            default => throw new \InvalidArgumentException('Not followed: ' . $publicName),
        }];
    }

    /** @return array<string, string> interaction => kind, of the interactions about the party not retracted */
    public function with(string $party): array
    {
        $with = [];
        foreach ($this->interactions as $id => $known) {
            if (!$known['retracted'] && $known['about'] === $party) {
                $with[$id] = $known['kind'];
            }
        }

        return $with;
    }
}
