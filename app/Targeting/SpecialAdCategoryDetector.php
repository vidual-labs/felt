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
    /**
     * Word stems matched at word starts.
     *
     * @var array<string, list<string>>
     */
    private const LEXICON = [
        'EMPLOYMENT' => ['stellenangebot', 'stellenanzeige', 'stellenausschreibung', 'job', 'jobs', 'karriere', 'bewerbung', 'wir stellen ein', 'ausbildungsplatz', 'hiring', 'vacancy', 'job opening', 'career'],
        'HOUSING' => ['wohnung', 'immobilie', 'miete', 'mietwohnung', 'makler', 'eigentumswohnung', 'apartment', 'real estate', 'housing', 'home for sale', 'wohnungsbau', 'property management', 'hausverwaltung'],
        'FINANCIAL_PRODUCTS_SERVICES' => ['kredit', 'darlehen', 'finanzierung', 'versicherung', 'leasing', 'ratenkauf', 'geldanlage', 'credit card', 'kreditkarte', 'loan', 'mortgage', 'baufinanzierung', 'insurance', 'investment fund', 'brokerage', 'girokonto', 'bank account', 'hypothek'],
        'ISSUES_ELECTIONS_POLITICS' => ['wahl ', 'wahlen ', 'wahlkampf', 'partei', 'election', 'petition', 'referendum', 'volksabstimmung', 'political', 'politisch', 'kandidat', 'bürgerinitiative'],
    ];

    /**
     * Regular expressions matched anywhere, for German compounds ("Ratenkredit", "Landtagswahl",
     * "Pflegekraft (m/w/d)"). Kept specific to avoid false positives such as "Auswahl",
     * "akkreditiert", "Wettbewerb" or "Ferienwohnung".
     *
     * @var array<string, list<string>>
     */
    private const COMPOUNDS = [
        'EMPLOYMENT' => ['\\([mwd]\\/[mwd]\\/[mwd]\\)', 'minijob', 'nebenjob', '(?<!wett)bewerb(?:ung|er)', 'stellenangebot', 'ausbildungsstelle'],
        'HOUSING' => ['(?<!ferien)wohnung(?:en)?\\b', 'immobilien', 'mietwohnung', 'kaltmiete'],
        'FINANCIAL_PRODUCTS_SERVICES' => ['(?<!ak)kredit', 'darlehen', 'finanzierung', 'versicherung', 'hypothek'],
        'ISSUES_ELECTIONS_POLITICS' => ['(?:bürgermeister|landtags|bundestags|europa|kommunal|gemeinderats|stadtrats|nationalrats|präsidentschafts)wahl', 'partei(?:tag|programm)?\\b'],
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
        foreach (array_keys(self::LEXICON) as $value) {
            if (self::matches($text, self::LEXICON[$value], self::COMPOUNDS[$value])) {
                $categories[] = SpecialAdCategory::from($value);
            }
        }

        return array_values(array_unique($categories, SORT_REGULAR));
    }

    /**
     * @param  list<string>  $stems  matched at word starts
     * @param  list<string>  $patterns  regular expressions matched anywhere
     */
    public static function matches(string $text, array $stems, array $patterns = []): bool
    {
        foreach ($stems as $stem) {
            if (preg_match('/(?<![\p{L}])'.preg_quote($stem, '/').'/u', $text) === 1) {
                return true;
            }
        }
        foreach ($patterns as $pattern) {
            if (preg_match('/'.$pattern.'/u', $text) === 1) {
                return true;
            }
        }

        return false;
    }
}
