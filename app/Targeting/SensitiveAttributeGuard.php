<?php

declare(strict_types=1);

namespace App\Targeting;

/**
 * Detects targeting options that would reach people through sensitive attributes
 * (health, religion, politics, sexual orientation, ethnicity, trade union membership). Such segments are never allowed.
 */
final class SensitiveAttributeGuard
{
    /**
     * Lower-case word stems (English and German). Matched at word starts.
     *
     * @var array<string, list<string>>
     */
    private const LEXICON = [
        'health' => [
            'disease', 'diabetes', 'cancer', 'tumor', 'tumour', 'alzheimer', 'dementia', 'depression', 'anxiety disorder',
            'mental illness', 'hiv', 'aids', 'chronic illness', 'chronic pain', 'disabilit', 'pregnan', 'infertil',
            'obesity', 'arthritis', 'asthma', 'epilep', 'parkinson', 'addiction', 'alcoholism', 'therapy for',
            'krankheit', 'erkrankung', 'krebs', 'demenz', 'schwanger', 'behinderung', 'sucht', 'depressi',
            'mental health', 'psychische gesundheit', 'psychotherap', 'burnout', 'burn-out', 'adhs', 'adhd', 'autis',
            'rheuma', 'tinnitus', 'hörgerät', 'hearing aid', 'hearing loss', 'migräne', 'migraine', 'herzinfarkt',
            'heart attack', 'schlaganfall', 'stroke survivor', 'allergi', 'allergy', 'zöliakie', 'celiac', 'coeliac',
            'kinderwunsch', 'ivf', 'künstliche befruchtung', 'wechseljahr', 'menopaus', 'inkontinen',
            'incontinen', 'pflegebedürftig', 'rollstuhl', 'wheelchair', 'weight loss', 'gewichtsverlust', 'abnehmen', 'abnehmspritze',
            'erectile', 'erektil', 'impoten', 'sexually transmitted',
        ],
        'religion' => [
            'religio', 'christian', 'catholic', 'protestant', 'islam', 'muslim', 'jewish', 'judaism', 'hindu', 'buddhis',
            'church', 'bible', 'quran', 'koran', 'mosque', 'synagogue', 'atheis', 'kirche', 'glaube', 'christentum',
            'evangelisch', 'katholisch', 'moschee', 'christlich', 'jüdisch', 'judentum', 'juden', 'jews', 'synagog',
            'moslem', 'halal', 'kosher', 'koscher', 'ramadan', 'gottesdienst', 'freikirch', 'sikh',
        ],
        'politics' => [
            'politic', 'political party', 'election', 'conservatism', 'liberalism', 'socialism', 'democratic party',
            'republican party', 'cdu', 'csu', 'spd', 'afd', 'fdp', 'die grünen', 'die linke', 'övp', 'spö', 'svp',
            'partei', 'politik', 'wahlkampf', 'bündnis 90', 'grüne wähler', 'stammwähler', 'wechselwähler',
            'wählerschaft',
        ],
        'sexual_orientation' => [
            'lgbt', 'gay', 'lesbian', 'bisexu', 'homosexu', 'queer', 'transgender', 'transsexu', 'trans women', 'trans men',
            'transfrau', 'transmann', 'transmänner', 'pride parade', 'christopher street day', 'schwul', 'lesbisch',
        ],
        'ethnicity' => [
            'ethnic', 'african american', 'hispanic', 'latino', 'latina', 'asian american', 'arab ', 'turkish community',
            'migrant', 'immigrant', 'expat community', 'racial', 'ethnie', 'migrationshintergrund', 'ausländer',
            'türken', 'türkischstämmig', 'russlanddeutsch', 'flüchtling', 'geflüchtet', 'refugee', 'asylbewerber',
            'asylsuchend', 'asylum seeker',
        ],
        'trade_union' => [
            'gewerkschaft', 'trade union', 'labor union', 'labour union', 'ver.di', 'ig metall',
        ],
    ];

    /**
     * Regular expressions matched anywhere, for German compounds ("Brustkrebs", "Herzerkrankung",
     * "Alkoholsucht", "Freikirche"). Specific on purpose: "gesucht" or "besucht" must not match.
     *
     * @var array<string, list<string>>
     */
    private const COMPOUNDS = [
        'health' => ['krebs(?:erkrank|patient|vorsorge|therapie)?', 'erkrankung', 'krankheit', 'diabet', 'demenz', '(?:alkohol|drogen|spiel|mager|kauf|medikamenten|nikotin)sucht', 'depression'],
        'religion' => ['(?:frei|land|pfarr|dorf)?kirche(?:n|ngemeinde)?\\b', 'gemeindehaus der', 'gottesdienst', 'moschee'],
        'politics' => ['partei(?:tag|programm|mitglied)?\\b', '(?:landtags|bundestags|europa|kommunal)wahl'],
        'sexual_orientation' => ['lgbt', 'queer'],
        'ethnicity' => ['migrationshintergrund'],
        'trade_union' => ['gewerkschaft'],
    ];

    /** Meta taxonomy path segments that are sensitive as a whole. */
    private const SENSITIVE_PATHS = [
        'health' => ['health', 'medical conditions'],
        'religion' => ['religion', 'religion and spirituality'],
        'politics' => ['politics', 'politics and social issues'],
    ];

    /**
     * @param  list<string>  $path  Meta taxonomy path of the option, if known
     * @return string|null the sensitive category, or null if the option is fine
     */
    public function check(string $name, array $path = []): ?string
    {
        $haystack = ' '.mb_strtolower($name).' ';

        foreach (self::LEXICON as $category => $stems) {
            if (SpecialAdCategoryDetector::matches($haystack, $stems, self::COMPOUNDS[$category])) {
                return $category;
            }
        }

        foreach ($path as $segment) {
            $segment = mb_strtolower($segment);
            foreach (self::SENSITIVE_PATHS as $category => $segments) {
                if (in_array($segment, $segments, true)) {
                    return $category;
                }
            }
        }

        return null;
    }

    public static function label(string $category): string
    {
        return match ($category) {
            'health' => 'health',
            'religion' => 'religion',
            'politics' => 'political opinion',
            'sexual_orientation' => 'sexual orientation',
            'ethnicity' => 'ethnicity',
            'trade_union' => 'trade union membership',
            default => $category,
        };
    }
}
