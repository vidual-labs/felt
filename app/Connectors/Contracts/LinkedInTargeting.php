<?php

declare(strict_types=1);

namespace App\Connectors\Contracts;

use App\Connectors\Data\LinkedInEntity;

/**
 * LinkedIn Marketing API: ad targeting entities and audience counts.
 *
 * Facets are named without their URN prefix: "titles" stands for urn:li:adTargetingFacet:titles.
 */
interface LinkedInTargeting extends Connector
{
    /** Facets with a fixed, short list of entities; they are listed, not searched. */
    public const LISTED_FACETS = ['jobFunctions', 'seniorities', 'staffCountRanges', 'industries', 'interfaceLocales'];

    /** Facets searched by typeahead. */
    public const SEARCHED_FACETS = ['titles', 'skills', 'locations'];

    /**
     * Typeahead search in one facet.
     *
     * @return list<LinkedInEntity>
     */
    public function search(string $facet, string $query, int $limit = 10): array;

    /**
     * All entities of a listed facet.
     *
     * @return list<LinkedInEntity>
     */
    public function entities(string $facet): array;

    /**
     * Total LinkedIn members matching the criteria, or null if unavailable. `include` is a list of groups
     * combined with AND; inside a group every entity of every facet is combined with OR. `exclude` removes
     * anyone matching any of its entities.
     *
     * @param  array{include: list<array<string, list<string>>>, exclude: array<string, list<string>>}  $criteria  facet => entity URNs
     */
    public function audienceCount(array $criteria): ?int;
}
