<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Enums\CampaignGoal;
use App\Enums\DecisionMode;
use App\Enums\MarketRelationship;
use App\Enums\PersonaType;
use App\Models\Project;
use App\Personas\PersonaTypePlanner;
use Tests\TestCase;

final class PersonaTypePlannerTest extends TestCase
{
    /** @return list<PersonaType> */
    private function plan(Project $project): array
    {
        return array_column((new PersonaTypePlanner)->plan($project), 'type');
    }

    public function test_every_plan_has_three_to_six_personas_and_ends_with_a_negative_persona(): void
    {
        foreach (MarketRelationship::cases() as $market) {
            foreach (CampaignGoal::cases() as $goal) {
                foreach (DecisionMode::cases() as $mode) {
                    $types = $this->plan(Project::factory()->make([
                        'market_relationship' => $market, 'campaign_goal' => $goal, 'decision_mode' => $mode,
                    ]));

                    $this->assertGreaterThanOrEqual(PersonaTypePlanner::MIN, count($types));
                    $this->assertLessThanOrEqual(PersonaTypePlanner::MAX, count($types));
                    $this->assertSame(PersonaType::Negative, end($types));
                    $this->assertCount(1, array_filter($types, static fn (PersonaType $t): bool => $t->isNegative()));
                }
            }
        }
    }

    public function test_complex_b2b_decisions_get_the_buying_center(): void
    {
        $types = $this->plan(Project::factory()->b2bComplex()->make());

        foreach ([PersonaType::DecisionMaker, PersonaType::User, PersonaType::Influencer, PersonaType::Gatekeeper] as $role) {
            $this->assertContains($role, $types);
        }
    }

    public function test_recruiting_gets_applicants_and_a_multiplier(): void
    {
        $types = $this->plan(Project::factory()->recruiting()->make());

        $this->assertSame([PersonaType::Applicant, PersonaType::Applicant, PersonaType::Multiplier, PersonaType::Negative], $types);
    }

    public function test_consumer_sales_include_existing_customers(): void
    {
        $types = $this->plan(Project::factory()->make(['market_relationship' => MarketRelationship::B2C, 'campaign_goal' => CampaignGoal::Sales]));

        $this->assertContains(PersonaType::ExistingCustomer, $types);
    }
}
