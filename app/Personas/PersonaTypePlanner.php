<?php

declare(strict_types=1);

namespace App\Personas;

use App\Enums\CampaignGoal;
use App\Enums\DecisionMode;
use App\Enums\MarketRelationship;
use App\Enums\PersonaType;
use App\Enums\TicketSize;
use App\Models\Project;

/**
 * Chooses 3–6 persona types from the project's classification dimensions.
 * There is always exactly one negative persona (it feeds the exclusions).
 */
final class PersonaTypePlanner
{
    public const MIN = 3;

    public const MAX = 6;

    /**
     * @return list<array{type: PersonaType, focus: string}>
     */
    public function plan(Project $project): array
    {
        $types = match (true) {
            $project->campaign_goal === CampaignGoal::Recruiting => [
                [PersonaType::Applicant, 'Experienced professional in the field, open to change'],
                [PersonaType::Applicant, 'Career changer or returner with transferable skills'],
                [PersonaType::Multiplier, 'Employees and peers who refer candidates'],
            ],
            $project->market_relationship === MarketRelationship::NonProfit
                || $project->campaign_goal === CampaignGoal::MembersDonations => [
                    [PersonaType::Buyer, 'Supporter, donor or member'],
                    [PersonaType::Multiplier, 'Advocate who spreads the cause'],
                ],
            in_array($project->market_relationship, [MarketRelationship::B2B, MarketRelationship::B2G], true)
                && $project->decision_mode === DecisionMode::Complex => [
                    [PersonaType::DecisionMaker, 'Signs off the budget'],
                    [PersonaType::User, 'Uses the solution day to day'],
                    [PersonaType::Influencer, 'Prepares the decision, evaluates providers'],
                    [PersonaType::Gatekeeper, 'Purchasing or IT, controls supplier access'],
                ],
            in_array($project->market_relationship, [MarketRelationship::B2B, MarketRelationship::B2G], true) => [
                [PersonaType::DecisionMaker, 'Owner or manager who decides'],
                [PersonaType::User, 'Uses the offer day to day'],
            ],
            $project->market_relationship === MarketRelationship::B2B2C => [
                [PersonaType::Buyer, 'End customer'],
                [PersonaType::DecisionMaker, 'Channel partner or reseller who lists the offer'],
            ],
            default => $this->consumerTypes($project),
        };

        if ($project->campaign_goal === CampaignGoal::EventAttendance && ! $this->has($types, PersonaType::Multiplier)) {
            $types[] = [PersonaType::Multiplier, 'Brings friends or colleagues along'];
        }

        // Keep at least two positive personas and at most MAX - 1 (one slot for the negative persona).
        if (count($types) < self::MIN - 1) {
            $types[] = [PersonaType::ExistingCustomer, 'Existing customers for retention and upsell'];
        }
        $types = array_slice($types, 0, self::MAX - 1);
        $types[] = [PersonaType::Negative, 'Looks similar but should be excluded'];

        return array_map(static fn (array $t): array => ['type' => $t[0], 'focus' => $t[1]], $types);
    }

    /**
     * @return list<array{0: PersonaType, 1: string}>
     */
    private function consumerTypes(Project $project): array
    {
        $types = [[PersonaType::Buyer, 'Core end customer']];

        if ($project->decision_mode !== DecisionMode::Impulse || $project->ticket_size === TicketSize::High) {
            $types[] = [PersonaType::Buyer, 'Second segment with a different motivation'];
        } else {
            $types[] = [PersonaType::Buyer, 'Occasion-driven segment (gifts, groups, events)'];
        }

        if (in_array($project->campaign_goal, [CampaignGoal::Sales, CampaignGoal::AppInstalls], true)) {
            $types[] = [PersonaType::ExistingCustomer, 'Existing customers for retention and upsell'];
        }

        return $types;
    }

    /**
     * @param  list<array{0: PersonaType, 1: string}>  $types
     */
    private function has(array $types, PersonaType $type): bool
    {
        foreach ($types as $t) {
            if ($t[0] === $type) {
                return true;
            }
        }

        return false;
    }
}
