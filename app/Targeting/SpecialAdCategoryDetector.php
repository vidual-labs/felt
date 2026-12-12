<?php

declare(strict_types=1);

namespace App\Targeting;

use App\Enums\CampaignGoal;
use App\Enums\SpecialAdCategory;
use App\Models\Project;

/**
 * Detects Meta special ad categories from the campaign goal and the offer.
 */
final class SpecialAdCategoryDetector
{
    /** @var array<string, list<string>> */
    private const LEXICON = [
        'HOUSING' => ['wohnung', 'immobilie', 'miete', 'mietwohnung', 'makler', 'eigentumswohnung', 'apartment', 'real estate', 'housing', 'home for sale', 'wohnungsbau', 'property management', 'hausverwaltung'],
        'FINANCIAL_PRODUCTS_SERVICES' => ['kredit', 'darlehen', 'finanzierung', 'versicherung', 'leasing', 'ratenkauf', 'geldanlage', 'credit card', 'kreditkarte', 'loan', 'mortgage', 'baufinanzierung', 'insurance', 'investment fund', 'brokerage', 'girokonto', 'bank account'],
        'ISSUES_ELECTIONS_POLITICS' => ['wahl ', 'wahlen ', 'wahlkampf', 'partei', 'election', 'petition', 'referendum', 'volksabstimmung', 'political', 'politisch', 'kandidat', 'bürgerinitiative'],
    ];

    /**
     * @return list<SpecialAdCategory>
     */
    public function detect(Project $project): array
    {
        $categories = [];

        if ($project->campaign_goal === CampaignGoal::Recruiting) {
            $categories[] = SpecialAdCategory::Employment;
        }

        $text = ' '.mb_strtolower($project->client_name.' '.$project->offer_description).' ';
        foreach (self::LEXICON as $value => $stems) {
            foreach ($stems as $stem) {
                if (preg_match('/(?<![\p{L}])'.preg_quote($stem, '/').'/u', $text) === 1) {
                    $categories[] = SpecialAdCategory::from($value);
                    break;
                }
            }
        }

        return array_values(array_unique($categories, SORT_REGULAR));
    }
}
