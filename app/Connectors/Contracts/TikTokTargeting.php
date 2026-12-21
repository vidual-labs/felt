<?php

declare(strict_types=1);

namespace App\Connectors\Contracts;

use App\Connectors\Data\TikTokOption;

/**
 * TikTok API for Business (Marketing API): targeting options and audience size.
 *
 * TikTok's interest and action categories are short, fixed taxonomies, so they are listed in full and
 * matched locally; there is no free-text search.
 */
interface TikTokTargeting extends Connector
{
    /** Action scenes felt uses for behaviours: people who interacted with videos or with creators of a category. */
    public const SCENES = ['video_interaction' => 'VIDEO_RELATED', 'creator_interaction' => 'CREATOR_RELATED'];

    /**
     * All interest categories (type "interest").
     *
     * @return list<TikTokOption>
     */
    public function interestCategories(): array;

    /**
     * All action categories of one behaviour type ("video_interaction" or "creator_interaction").
     *
     * @return list<TikTokOption>
     */
    public function actionCategories(string $type): array;

    /**
     * Targetable locations: countries, provinces/states and cities, each with its country code.
     *
     * @return list<TikTokOption>
     */
    public function locations(): array;

    /**
     * Targetable languages; the id is the language code ("de").
     *
     * @return list<TikTokOption>
     */
    public function languages(): array;

    /**
     * Estimated audience size range, or null if unavailable.
     *
     * @param  array{location_ids: list<string>, languages: list<string>, age_groups: list<string>, gender: string, interest_category_ids: list<string>, actions: list<array{scene: string, category_ids: list<string>, period_days: int, user_actions: list<string>}>}  $criteria
     * @return array{lower: int, upper: int}|null
     */
    public function audienceSize(array $criteria): ?array;
}
