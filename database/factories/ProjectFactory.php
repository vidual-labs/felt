<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\CampaignGoal;
use App\Enums\DecisionMode;
use App\Enums\MarketRelationship;
use App\Enums\ProjectStatus;
use App\Enums\Reach;
use App\Enums\TicketSize;
use App\Models\Project;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Project>
 */
class ProjectFactory extends Factory
{
    protected $model = Project::class;

    public function definition(): array
    {
        return [
            'client_name' => 'Weinbar '.$this->faker->lastName(),
            'website' => 'https://www.example-weinbar.de',
            'offer_description' => 'Natural wine bar with small plates, tastings and private events in Munich. Wine by the glass, seasonal food.',
            'language' => 'de',
            'regions' => [[
                'type' => 'radius', 'label' => 'München', 'country' => 'DE',
                'latitude' => 48.1372, 'longitude' => 11.5756, 'radius_km' => 10, 'postal_codes' => [],
            ]],
            'competitors' => [['name' => 'Vinothek Lindner', 'website' => null]],
            'campaign_goal' => CampaignGoal::Sales,
            'market_relationship' => MarketRelationship::B2C,
            'reach' => Reach::Hyperlocal,
            'decision_mode' => DecisionMode::Impulse,
            'ticket_size' => TicketSize::Low,
            'confidential_notes' => null,
            'status' => ProjectStatus::Draft,
        ];
    }

    public function b2bComplex(): static
    {
        return $this->state(fn (): array => [
            'client_name' => 'Nordlicht Fördertechnik GmbH',
            'website' => 'https://www.example-foerdertechnik.de',
            'offer_description' => 'Planung und Bau von Fördertechnik und Intralogistik-Anlagen für mittelständische Produktions- und Logistikunternehmen.',
            'regions' => [
                ['type' => 'country', 'label' => 'Germany', 'country' => 'DE'],
                ['type' => 'country', 'label' => 'Austria', 'country' => 'AT'],
                ['type' => 'country', 'label' => 'Switzerland', 'country' => 'CH'],
            ],
            'competitors' => [['name' => 'Kreisel Intralogistik', 'website' => null]],
            'campaign_goal' => CampaignGoal::Leads,
            'market_relationship' => MarketRelationship::B2B,
            'reach' => Reach::Dach,
            'decision_mode' => DecisionMode::Complex,
            'ticket_size' => TicketSize::High,
        ]);
    }

    public function recruiting(): static
    {
        return $this->state(fn (): array => [
            'client_name' => 'Pflegedienst Sonnenhof',
            'website' => 'https://www.example-pflegedienst.de',
            'offer_description' => 'Ambulanter Pflegedienst in Leipzig sucht Pflegefachkräfte und Pflegehelfer in Voll- und Teilzeit.',
            'regions' => [['type' => 'radius', 'label' => 'Leipzig', 'country' => 'DE', 'latitude' => 51.3397, 'longitude' => 12.3731, 'radius_km' => 15]],
            'competitors' => [],
            'campaign_goal' => CampaignGoal::Recruiting,
            'market_relationship' => MarketRelationship::B2C,
            'reach' => Reach::Regional,
            'decision_mode' => DecisionMode::Considered,
            'ticket_size' => TicketSize::Medium,
        ]);
    }

    public function withConfidentialNotes(string $notes = 'Margins are highest on private events. Most regulars are neighbours from the old town.'): static
    {
        return $this->state(fn (): array => ['confidential_notes' => $notes]);
    }
}
