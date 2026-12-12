<?php

declare(strict_types=1);

namespace App\Research\Handlers;

use App\Connectors\Contracts\KeywordPlanner;
use App\Connectors\Data\KeywordIdea;
use App\Enums\CampaignGoal;
use App\Enums\SignalKind;
use App\Models\Project;
use App\Models\Source;
use App\Research\SignalWriter;
use App\Research\SourceHandler;
use App\Targeting\Locale;

/**
 * Keyword ideas and volumes from Google Ads Keyword Planner, seeded from the offer and website.
 */
final class KeywordPlannerHandler implements SourceHandler
{
    private const STOPWORDS = [
        'und', 'oder', 'der', 'die', 'das', 'den', 'dem', 'des', 'ein', 'eine', 'einen', 'mit', 'für', 'von', 'auf', 'aus',
        'bei', 'im', 'in', 'zu', 'zum', 'zur', 'wir', 'sie', 'ihr', 'unser', 'unsere', 'ist', 'sind', 'auch', 'als', 'nach',
        'the', 'and', 'for', 'with', 'from', 'our', 'your', 'that', 'this', 'are', 'was', 'you', 'who', 'into', 'their',
        'über', 'unter', 'sowie', 'werden', 'wird', 'haben', 'durch', 'mehr', 'alle', 'jede', 'jeden', 'ihre', 'ihren',
        'have', 'has', 'more', 'all', 'each', 'every', 'also', 'than', 'them', 'they', 'will', 'can', 'about', 'up',
        // Generic business and market words that make poor search seeds on their own.
        'projects', 'project', 'projekte', 'projekt', 'company', 'companies', 'unternehmen', 'firma', 'firmen',
        'service', 'services', 'leistung', 'leistungen', 'angebot', 'angebote', 'offer', 'offers', 'customers', 'kunden',
        'region', 'regional', 'dach', 'europe', 'europa', 'national', 'international', 'mid-sized', 'mittelständische',
        'full', 'part', 'time', 'voll', 'teilzeit', 'vollzeit', 'small', 'large', 'best', 'beste', 'neue', 'new',
        'hiring', 'hires', 'looking', 'wanted', 'sucht', 'suchen', 'gesucht', 'stellen', 'jobs', 'job',
    ];

    public function __construct(
        private readonly KeywordPlanner $planner,
        private readonly SignalWriter $signals,
    ) {}

    public function usesFake(): bool
    {
        return $this->planner->isFake();
    }

    public function handle(Source $source): int
    {
        $project = $source->project;
        $seeds = $this->seeds($project);
        $source->reportProgress(30, 'Fetching keyword ideas for: '.implode(', ', $seeds));

        $ideas = $this->planner->ideas(
            $seeds,
            $project->website,
            Locale::googleGeoTargetIds($project->countries()),
            Locale::googleLanguageId($project->language),
            40,
        );

        usort($ideas, static fn (KeywordIdea $a, KeywordIdea $b): int => $b->avgMonthlySearches <=> $a->avgMonthlySearches);

        $count = 0;
        foreach (array_slice($ideas, 0, 20) as $idea) {
            $this->signals->write(
                $source,
                SignalKind::Keyword,
                $idea->text,
                sprintf(
                    '%s searches per month, competition %s, top-of-page bid %s–%s %s.',
                    number_format($idea->avgMonthlySearches),
                    strtolower($idea->competition),
                    $idea->cpcLow ?? '?',
                    $idea->cpcHigh ?? '?',
                    $this->planner->currency(),
                ),
                'https://ads.google.com/aw/keywordplanner/ideas/new?keyword='.rawurlencode($idea->text),
                min(0.9, 0.3 + log10(max(10, $idea->avgMonthlySearches)) / 8),
                [
                    'avg_monthly_searches' => $idea->avgMonthlySearches,
                    'competition' => $idea->competition,
                    'cpc_low' => $idea->cpcLow,
                    'cpc_high' => $idea->cpcHigh,
                    'currency' => $this->planner->currency(),
                ],
            );
            $count++;
        }

        return $count;
    }

    /**
     * Seed keywords from the offer description: German nouns are capitalised mid-sentence, so
     * capitalised words are preferred; otherwise the most frequent content words are used.
     *
     * @return list<string>
     */
    public function seeds(Project $project): array
    {
        preg_match_all('/\p{L}[\p{L}\-]{3,}/u', $project->offer_description, $matches);

        // Place names are targeted through locations, not keywords.
        $places = [];
        foreach ($project->regionList() as $region) {
            foreach (preg_split('/[\s,\-\/]+/u', mb_strtolower($region->label.' '.Locale::countryName($region->country))) ?: [] as $part) {
                $places[$part] = true;
            }
        }

        $counts = [];
        foreach ($matches[0] as $index => $word) {
            $lower = mb_strtolower($word);
            if (in_array($lower, self::STOPWORDS, true) || isset($places[$lower])) {
                continue;
            }
            $isNoun = $project->language === 'de' && $index > 0 && mb_strtoupper(mb_substr($word, 0, 1)) === mb_substr($word, 0, 1);
            $counts[$lower] = ($counts[$lower] ?? 0) + ($isNoun ? 2 : 1);
        }
        arsort($counts);
        $seeds = array_slice(array_keys($counts), 0, 5);

        if ($project->campaign_goal === CampaignGoal::Recruiting) {
            $seeds = array_map(static fn (string $s): string => $s.' jobs', array_slice($seeds, 0, 3));
        }

        return array_values($seeds);
    }
}
