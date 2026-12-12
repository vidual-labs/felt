<?php

declare(strict_types=1);

namespace App\Connectors\Data;

final readonly class KeywordIdea
{
    /**
     * @param  'LOW'|'MEDIUM'|'HIGH'|'UNSPECIFIED'  $competition
     */
    public function __construct(
        public string $text,
        public int $avgMonthlySearches,
        public string $competition,
        public ?float $cpcLow,
        public ?float $cpcHigh,
    ) {}
}
