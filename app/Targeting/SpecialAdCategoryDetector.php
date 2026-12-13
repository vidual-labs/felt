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
        'EMPLOYMENT' => ['stellenangebot', 'stellenanzeige', 'stellenausschreibung', 'job', 'jobs', 'karriere', 'bewerbung', 'wir stellen ein', 'ausbildungsplatz', 'hiring', 'vacancy', 'job opening', 'career', 'stellenmarkt', 'jobbörse', 'azubi', 'personalvermittlung', 'personaldienstleist', 'zeitarbeit', 'arbeitnehmerüberlassung', 'recruiting', 'recruitment', 'mitarbeiter gesucht', 'mitarbeitende gesucht', 'verstärkung gesucht', 'wir suchen verstärkung'],
        'HOUSING' => ['wohnung', 'immobilie', 'miete', 'mietwohnung', 'makler', 'eigentumswohnung', 'apartment', 'real estate', 'housing', 'home for sale', 'wohnungsbau', 'property management', 'hausverwaltung', 'fertighaus', 'eigenheim', 'bauträger', 'grundstück kaufen', 'grundstücksverkauf', 'haus kaufen', 'hauskauf', 'haus mieten', 'wg-zimmer', 'wg zimmer', 'wohnheim', 'studentenwohnheim', 'neubauprojekt', 'reihenhaus', 'doppelhaushälfte', 'einfamilienhaus', 'mehrfamilienhaus', 'mortgage broker', 'rental apartment', 'apartment for rent', 'house for rent'],
        'FINANCIAL_PRODUCTS_SERVICES' => ['kredit', 'darlehen', 'finanzierung', 'versicherung', 'leasing', 'ratenkauf', 'geldanlage', 'credit card', 'kreditkarte', 'loan', 'mortgage', 'baufinanzierung', 'insurance', 'investment fund', 'brokerage', 'girokonto', 'bank account', 'hypothek', 'ratenzahlung', 'bauspar', 'altersvorsorge', 'etf', 'sparplan', 'krypto', 'crypto', 'bitcoin', 'sparkasse', 'volksbank', 'raiffeisen', 'vermögensberat', 'vermögensverwalt', 'finanzberat', 'finanzanlage', 'wealth management', 'pension plan', 'retirement plan', 'buy now pay later', 'tagesgeld', 'festgeld', 'aktiendepot', 'privatkredit', 'konsumkredit', 'schufa'],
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
        'EMPLOYMENT' => ['\\([mwd]\\/[mwd]\\/[mwd]\\)', '\\([mwd]\\/[wmd]\\)', 'minijob', 'nebenjob', '(?<!wett)bewerb(?:ung|er)', 'stellenangebot', 'ausbildungsstelle', 'stellenbörse', 'jobportal'],
        'HOUSING' => ['(?<!ferien)wohnung(?:en)?\\b', 'immobilien', 'mietwohnung', 'kaltmiete', 'fertighäuser', 'eigenheim', '(?:bau|wohn)grundstück', 'wohnanlage'],
        'FINANCIAL_PRODUCTS_SERVICES' => ['(?<!ak)kredit', 'darlehen', 'finanzierung', 'versicherung', 'hypothek', 'bausparen', 'bausparvertrag', 'vorsorge(?:plan|vertrag|produkt)', 'etf-sparplan', '(?:aktien|wertpapier)depot', 'geldanlage', 'kryptowährung'],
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
