<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Project;
use App\Research\ResearchPipeline;
use Illuminate\Database\Seeder;

/**
 * Three demo clients that run end to end on fake connectors and fake models:
 * a hyperlocal wine bar, a DACH B2B machine builder with a buying center and a care service
 * that recruits (employment special ad category, confidential briefing on the local model).
 *
 * Run with `php artisan felt:demo` (forces fakes and runs the pipeline synchronously).
 */
final class DemoSeeder extends Seeder
{
    /** @var list<array<string, mixed>> */
    public const PROJECTS = [
        [
            'client_name' => 'Weinbar Kellerkind',
            'website' => 'https://www.example-weinbar.de',
            'offer_description' => 'Natural wine bar in Munich Haidhausen: wine by the glass, small seasonal plates, monthly tastings and private events for up to 30 guests.',
            'language' => 'de',
            'regions' => [['type' => 'radius', 'label' => 'München-Haidhausen', 'country' => 'DE', 'latitude' => 48.1300, 'longitude' => 11.5950, 'radius_km' => 8, 'postal_codes' => []]],
            'competitors' => [['name' => 'Vinothek Lindner', 'website' => null], ['name' => 'Bar Rebstock', 'website' => null]],
            'campaign_goal' => 'sales',
            'market_relationship' => 'b2c',
            'reach' => 'hyperlocal',
            'decision_mode' => 'impulse',
            'ticket_size' => 'low',
            'confidential_notes' => null,
        ],
        [
            'client_name' => 'Nordlicht Fördertechnik GmbH',
            'website' => 'https://www.example-foerdertechnik.de',
            'offer_description' => 'Planning and construction of conveyor systems and intralogistics for mid-sized manufacturers and logistics companies in the DACH region. Projects from 250,000 €.',
            'language' => 'de',
            'regions' => [
                ['type' => 'country', 'label' => 'Germany', 'country' => 'DE', 'latitude' => null, 'longitude' => null, 'radius_km' => null, 'postal_codes' => []],
                ['type' => 'country', 'label' => 'Austria', 'country' => 'AT', 'latitude' => null, 'longitude' => null, 'radius_km' => null, 'postal_codes' => []],
                ['type' => 'country', 'label' => 'Switzerland', 'country' => 'CH', 'latitude' => null, 'longitude' => null, 'radius_km' => null, 'postal_codes' => []],
            ],
            'competitors' => [['name' => 'Kreisel Intralogistik', 'website' => null]],
            'campaign_goal' => 'leads',
            'market_relationship' => 'b2b',
            'reach' => 'dach',
            'decision_mode' => 'complex',
            'ticket_size' => 'high',
            'confidential_notes' => null,
        ],
        [
            'client_name' => 'Pflegedienst Sonnenhof',
            'website' => 'https://www.example-pflegedienst.de',
            'offer_description' => 'Home care service in Leipzig hiring registered nurses and care assistants, full and part time, with fixed shift plans and a company car.',
            'language' => 'de',
            'regions' => [['type' => 'radius', 'label' => 'Leipzig', 'country' => 'DE', 'latitude' => 51.3397, 'longitude' => 12.3731, 'radius_km' => 15, 'postal_codes' => []]],
            'competitors' => [],
            'campaign_goal' => 'recruiting',
            'market_relationship' => 'b2c',
            'reach' => 'regional',
            'decision_mode' => 'considered',
            'ticket_size' => 'medium',
            'confidential_notes' => 'Exit interviews: nurses left mainly because of unpredictable weekend shifts. Best hires came through employee referrals (bonus 1,000 €).',
        ],
    ];

    public function run(ResearchPipeline $pipeline): void
    {
        foreach (self::PROJECTS as $attributes) {
            $project = Project::query()->updateOrCreate(['client_name' => $attributes['client_name']], $attributes);
            $pipeline->start($project, continue: true);
        }
    }
}
