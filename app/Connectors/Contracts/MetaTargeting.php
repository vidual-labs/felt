<?php

declare(strict_types=1);

namespace App\Connectors\Contracts;

use App\Connectors\Data\ReachEstimate;
use App\Connectors\Data\TargetingOption;

interface MetaTargeting extends Connector
{
    /**
     * Search real targeting options (Marketing API targeting search).
     *
     * @param  'interests'|'behaviors'  $type
     * @return list<TargetingOption>
     */
    public function search(string $query, string $type, int $limit = 10): array;

    /**
     * Resolve a language to Meta locale options.
     *
     * @return list<array{key: int, name: string}>
     */
    public function locales(string $languageName): array;

    /**
     * Estimated audience size for a Marketing API targeting spec, or null if unavailable.
     *
     * @param  array<string, mixed>  $targetingSpec
     */
    public function reachEstimate(array $targetingSpec): ?ReachEstimate;
}
