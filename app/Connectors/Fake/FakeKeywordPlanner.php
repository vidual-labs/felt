<?php

declare(strict_types=1);

namespace App\Connectors\Fake;

use App\Connectors\Contracts\KeywordPlanner;
use App\Connectors\Data\KeywordIdea;
use App\Fakes\FakeCatalog;

final class FakeKeywordPlanner implements KeywordPlanner
{
    private const MODIFIERS = [
        1001 => ['in der nähe', 'preise', 'erfahrungen', 'kaufen', 'vergleich', 'beste'],
        1000 => ['near me', 'price', 'reviews', 'buy', 'best', 'compare'],
    ];

    public function isFake(): bool
    {
        return true;
    }

    public function currency(): string
    {
        return 'EUR';
    }

    public function ideas(array $seeds, ?string $url, array $geoTargetIds, int $languageId, int $limit = 30): array
    {
        $modifiers = self::MODIFIERS[$languageId] ?? self::MODIFIERS[1000];
        $ideas = [];

        foreach (array_slice($seeds, 0, 6) as $seed) {
            $seed = mb_strtolower(trim($seed));
            if ($seed === '') {
                continue;
            }
            $ideas[$seed] = $this->idea($seed, $geoTargetIds, true);
            foreach (array_slice($modifiers, 0, 3) as $modifier) {
                $text = $seed.' '.$modifier;
                $ideas[$text] = $this->idea($text, $geoTargetIds, false);
            }
        }

        return array_slice(array_values($ideas), 0, $limit);
    }

    public function metrics(array $keywords, array $geoTargetIds, int $languageId): array
    {
        $metrics = [];
        foreach ($keywords as $keyword) {
            $text = mb_strtolower(trim($keyword));
            $metrics[$text] = $this->idea($text, $geoTargetIds, str_word_count($text) <= 2);
        }

        return $metrics;
    }

    /**
     * @param  list<int>  $geoTargetIds
     */
    private function idea(string $text, array $geoTargetIds, bool $head): KeywordIdea
    {
        $scale = in_array(2276, $geoTargetIds, true) || $geoTargetIds === [] ? 1.0 : 0.25;
        $volume = (int) round(FakeCatalog::number($text, $head ? 400 : 20, $head ? 9000 : 900) * $scale);
        $low = FakeCatalog::number('low'.$text, 20, 150) / 100;
        $competition = ['LOW', 'MEDIUM', 'HIGH'][FakeCatalog::number('c'.$text, 0, 2)];

        return new KeywordIdea($text, $volume, $competition, $low, round($low * 2.6, 2));
    }
}
