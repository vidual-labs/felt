<?php

declare(strict_types=1);

namespace App\Connectors\Contracts;

use App\Connectors\Data\KeywordIdea;

interface KeywordPlanner extends Connector
{
    /**
     * Keyword ideas with volumes for seed keywords and/or a URL.
     *
     * @param  list<string>  $seeds
     * @param  list<int>  $geoTargetIds  Google geo target constant ids
     * @return list<KeywordIdea>
     */
    public function ideas(array $seeds, ?string $url, array $geoTargetIds, int $languageId, int $limit = 30): array;

    /**
     * Historical metrics for exact keywords, keyed by lower-cased keyword text.
     *
     * @param  list<string>  $keywords
     * @param  list<int>  $geoTargetIds
     * @return array<string, KeywordIdea>
     */
    public function metrics(array $keywords, array $geoTargetIds, int $languageId): array;

    public function currency(): string;
}
