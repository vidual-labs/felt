<?php

declare(strict_types=1);

namespace App\Targeting;

use App\Audiences\CustomerAudiencePlanner;
use App\Connectors\Contracts\TikTokTargeting;
use App\Connectors\Data\TikTokOption;
use App\Enums\Platform;
use App\Enums\SpecialAdCategory;
use App\Enums\WarningCode;
use App\Enums\WarningSeverity;
use App\Models\Persona;
use App\Models\Project;
use App\Support\Region;

/**
 * Turns the "tiktok" part of a targeting draft into a TikTok block with validated interests, behaviours,
 * locations and language, the persona's age and gender, and an audience size estimate.
 *
 * Age and gender come from the persona's Meta block, so both platforms describe the same people. TikTok has
 * no interest exclusions, no radius and (in DACH) no postal code targeting. Interests and behaviours are
 * combined with OR; locations, language, age and gender with AND.
 */
final class TikTokSpecBuilder
{
    /** TikTok age groups (18+) with their age range. */
    public const AGE_GROUPS = [
        'AGE_18_24' => [18, 24], 'AGE_25_34' => [25, 34], 'AGE_35_44' => [35, 44], 'AGE_45_54' => [45, 54], 'AGE_55_100' => [55, 100],
    ];

    /** Interactions counted for behaviour targeting, per scene, and the look-back period TikTok offers. */
    public const VIDEO_ACTIONS = ['WATCHED_TO_END', 'LIKED', 'COMMENTED', 'SHARED'];

    public const CREATOR_ACTIONS = ['FOLLOWING', 'VIEW_HOMEPAGE'];

    public const ACTION_PERIOD_DAYS = 15;

    /** @var array<string, list<array<string, mixed>>> */
    private array $languageCache = [];

    /** @var list<TikTokOption>|null */
    private ?array $locationOptions = null;

    public function __construct(
        private readonly TikTokOptionValidator $validator,
        private readonly TikTokTargeting $targeting,
    ) {}

    /**
     * @param  array<string, mixed>  $draft  the "tiktok" part of the targeting draft
     * @param  array<string, mixed>  $meta  the persona's finished Meta block (age, gender, customer list exclusion)
     * @return array<string, mixed>
     */
    public function build(Project $project, Persona $persona, array $draft, array $meta, WarningBag $warnings): array
    {
        [$locations, $unresolved, $restrictions] = $this->locations($project, $persona, $warnings);
        $expansion = is_array($draft['targeting_expansion'] ?? null) ? $draft['targeting_expansion'] : [];
        $genders = array_values((array) ($meta['genders'] ?? []));

        return [
            'locations' => $locations,
            'unresolved_locations' => $unresolved,
            'languages' => $this->languages($project->language),
            'age_groups' => self::ageGroups((int) ($meta['age_min'] ?? 18), (int) ($meta['age_max'] ?? 65)),
            'gender' => match ($genders) {
                [1] => 'GENDER_MALE',
                [2] => 'GENDER_FEMALE',
                default => 'GENDER_UNLIMITED',
            },
            'interests' => $this->validated(self::strings($draft['interest_terms'] ?? []), 'interest', $persona, $warnings),
            'video_interactions' => [
                'categories' => $this->validated(self::strings($draft['video_interaction_terms'] ?? []), 'video_interaction', $persona, $warnings),
                'user_actions' => self::VIDEO_ACTIONS,
                'period_days' => self::ACTION_PERIOD_DAYS,
            ],
            'creator_interactions' => [
                'categories' => $this->validated(self::strings($draft['creator_interaction_terms'] ?? []), 'creator_interaction', $persona, $warnings),
                'user_actions' => self::CREATOR_ACTIONS,
                'period_days' => self::ACTION_PERIOD_DAYS,
            ],
            'excluded_custom_audiences' => ((array) ($meta['exclusions']['custom_audiences'] ?? [])) === []
                ? []
                : [sprintf('Customer list of existing customers (list "%s", customer file in TikTok Ads Manager)', CustomerAudiencePlanner::ALL)],
            'targeting_expansion' => [
                'enabled' => (bool) ($expansion['enabled'] ?? false),
                'rationale' => (string) ($expansion['rationale'] ?? ''),
            ],
            'rationale' => (string) ($draft['rationale'] ?? ''),
            'audience_size' => ['lower' => null, 'upper' => null, 'status' => 'unavailable'],
            'restrictions_applied' => $restrictions,
        ];
    }

    /**
     * TikTok's rules for housing, employment and credit ads: all adults, all genders, broad interests only.
     * Political ads are not allowed on TikTok at all; the spec builder skips TikTok for them.
     *
     * @param  array<string, mixed>  $tiktok
     * @param  list<SpecialAdCategory>  $categories
     * @return array<string, mixed>
     */
    public function applyCategories(array $tiktok, array $categories): array
    {
        $restricting = array_values(array_filter($categories, static fn (SpecialAdCategory $c): bool => $c->restrictsDetailedTargeting()));
        if ($restricting === []) {
            return $tiktok;
        }

        $applied = [];
        $all = array_keys(self::AGE_GROUPS);
        if ($tiktok['age_groups'] !== $all) {
            $applied[] = 'Age groups widened to all adults (18+).';
        }
        $tiktok['age_groups'] = $all;
        if ($tiktok['gender'] !== 'GENDER_UNLIMITED') {
            $applied[] = 'Gender targeting removed.';
        }
        $tiktok['gender'] = 'GENDER_UNLIMITED';
        $applied[] = sprintf(
            'Declare the special ad category (%s) on the TikTok campaign where TikTok offers it; TikTok then limits the interests and behaviours available. Review them in TikTok Ads Manager.',
            implode(', ', array_map(static fn (SpecialAdCategory $c): string => $c->label(), $restricting)),
        );

        $tiktok['restrictions_applied'] = array_values(array_unique(array_merge((array) $tiktok['restrictions_applied'], $applied)));

        return $tiktok;
    }

    /**
     * @param  array<string, mixed>  $tiktok
     * @return array{lower: int|null, upper: int|null, status: string}
     */
    public function checkAudience(Project $project, Persona $persona, array $tiktok, WarningBag $warnings): array
    {
        $size = $tiktok['locations'] === [] ? null : $this->targeting->audienceSize(self::toApiCriteria($tiktok));

        if ($size === null) {
            $warnings->add(WarningCode::ReachUnavailable, WarningSeverity::Info, 'TikTok did not return an audience size for this audience. Check it in TikTok Ads Manager.', Platform::TikTok, $persona->public_id);

            return ['lower' => null, 'upper' => null, 'status' => 'unavailable'];
        }

        /** @var array{min: int, max: int} $thresholds */
        $thresholds = config('felt.tiktok_audience_thresholds.'.$project->reach->value);
        $status = 'ok';

        if ($size['upper'] < $thresholds['min']) {
            $status = 'too_small';
            $warnings->add(
                WarningCode::AudienceTooSmall,
                WarningSeverity::Warning,
                sprintf('TikTok estimates %s–%s users, below %s for a %s campaign. Add interests or behaviours, widen the age groups, or enable targeting expansion.', number_format($size['lower']), number_format($size['upper']), number_format($thresholds['min']), strtolower($project->reach->label())),
                Platform::TikTok,
                $persona->public_id,
                $size,
            );
        } elseif ($size['lower'] > $thresholds['max']) {
            $status = 'too_broad';
            $warnings->add(
                WarningCode::AudienceTooBroad,
                WarningSeverity::Warning,
                sprintf('TikTok estimates %s–%s users, above %s. Narrow the age groups or locations.', number_format($size['lower']), number_format($size['upper']), number_format($thresholds['max'])),
                Platform::TikTok,
                $persona->public_id,
                $size,
            );
        }

        return ['lower' => $size['lower'], 'upper' => $size['upper'], 'status' => $status];
    }

    /**
     * Audience size criteria for a spec TikTok block.
     *
     * @param  array<string, mixed>  $tiktok
     * @return array{location_ids: list<string>, languages: list<string>, age_groups: list<string>, gender: string, interest_category_ids: list<string>, actions: list<array{scene: string, category_ids: list<string>, period_days: int, user_actions: list<string>}>}
     */
    public static function toApiCriteria(array $tiktok): array
    {
        $ids = static fn (mixed $items): array => array_values(array_unique(array_map(
            static fn (array $o): string => (string) $o['id'],
            array_values(array_filter((array) $items, 'is_array')),
        )));

        $actions = [];
        foreach (TikTokTargeting::SCENES as $type => $scene) {
            $block = (array) ($tiktok[$type.'s'] ?? []);
            $categories = $ids($block['categories'] ?? []);
            if ($categories !== []) {
                $actions[] = [
                    'scene' => $scene,
                    'category_ids' => $categories,
                    'period_days' => (int) ($block['period_days'] ?? self::ACTION_PERIOD_DAYS),
                    'user_actions' => array_values(array_map('strval', (array) ($block['user_actions'] ?? []))),
                ];
            }
        }

        return [
            'location_ids' => $ids($tiktok['locations'] ?? []),
            'languages' => $ids($tiktok['languages'] ?? []),
            'age_groups' => array_values(array_map('strval', (array) ($tiktok['age_groups'] ?? []))),
            'gender' => (string) ($tiktok['gender'] ?? 'GENDER_UNLIMITED'),
            'interest_category_ids' => $ids($tiktok['interests'] ?? []),
            'actions' => $actions,
        ];
    }

    /**
     * TikTok age groups covering an age range (65 stands for 65+).
     *
     * @return list<string>
     */
    public static function ageGroups(int $min, int $max): array
    {
        $min = max(18, min(65, $min));
        $max = $max >= 65 ? 100 : max($min, $max);
        $groups = [];
        foreach (self::AGE_GROUPS as $group => [$from, $to]) {
            if ($to >= $min && $from <= $max) {
                $groups[] = $group;
            }
        }

        return $groups;
    }

    /**
     * @param  list<string>  $terms
     * @return list<array<string, mixed>>
     */
    private function validated(array $terms, string $type, Persona $persona, WarningBag $warnings): array
    {
        $result = $this->validator->validate($terms, $type);
        $label = self::typeLabel($type);

        foreach ($result['events'] as $event) {
            match ($event['outcome']) {
                'replaced' => $warnings->add(
                    WarningCode::TikTokOptionReplaced,
                    WarningSeverity::Info,
                    sprintf('"%s" is not a TikTok %s; replaced by the closest real option "%s".', $event['term'], $label, $event['replacement'] ?? ''),
                    Platform::TikTok,
                    $persona->public_id,
                    $event,
                ),
                'dropped' => $warnings->add(
                    WarningCode::TikTokOptionDropped,
                    WarningSeverity::Warning,
                    sprintf('"%s" does not exist as a TikTok %s and was dropped.', $event['term'], $label),
                    Platform::TikTok,
                    $persona->public_id,
                    $event,
                ),
                'sensitive' => $warnings->add(
                    WarningCode::SensitiveAttributeExcluded,
                    WarningSeverity::Critical,
                    sprintf('"%s" would target people by %s. Sensitive segments are not allowed and were excluded.', $event['replacement'] ?? $event['term'], SensitiveAttributeGuard::label($event['category'] ?? '')),
                    Platform::TikTok,
                    $persona->public_id,
                    $event,
                ),
                default => null,
            };
        }

        return $result['items'];
    }

    /**
     * TikTok targets countries, provinces and cities; it has no radius targeting, and felt does not use
     * postal codes on TikTok.
     *
     * @return array{0: list<array<string, mixed>>, 1: list<string>, 2: list<string>}
     */
    private function locations(Project $project, Persona $persona, WarningBag $warnings): array
    {
        $locations = [];
        $unresolved = [];
        $restrictions = [];

        foreach ($project->regionList() as $region) {
            $option = match ($region->type) {
                'country' => $this->country($region->country),
                'postal_codes' => null,
                default => $this->cityOrRegion($region),
            };

            if ($region->type === 'radius' && $option !== null) {
                $restrictions[] = sprintf('TikTok has no radius targeting: "%s" uses the area of %s.', $region->label, $option->name);
            }

            if ($option === null) {
                // Fall back to the country, so the audience is still usable, and say so.
                $option = $this->country($region->country);
                $unresolved[] = $region->label.', '.$region->country;
                $warnings->add(
                    WarningCode::TikTokLocationUnresolved,
                    WarningSeverity::Warning,
                    $region->type === 'postal_codes'
                        ? sprintf('TikTok has no postal code targeting here: "%s" is targeted as %s. Narrow it by city in TikTok Ads Manager if needed.', $region->label, Locale::countryName($region->country))
                        : sprintf('"%s" was not found as a TikTok location and is targeted as %s. Set the location manually in TikTok Ads Manager.', $region->label, Locale::countryName($region->country)),
                    Platform::TikTok,
                    $persona->public_id,
                );
            }

            if ($option !== null && ! in_array($option->id, array_column($locations, 'id'), true)) {
                $locations[] = TikTokOptionValidator::item($option, $region->label, 'exact');
            }
        }

        return [$locations, array_values(array_unique($unresolved)), $restrictions];
    }

    /** City or region label, then its first part ("München-Haidhausen (+8 km)" → "München"). */
    private function cityOrRegion(Region $region): ?TikTokOption
    {
        $label = trim((string) preg_replace('/\s*\(.*\)\s*$/', '', $region->label));
        $first = trim(strtok($label, '-,/') ?: $label);

        return $this->place($label, $region->country) ?? ($first !== $label ? $this->place($first, $region->country) : null);
    }

    private function country(string $country): ?TikTokOption
    {
        foreach ($this->locationOptions() as $option) {
            if ($option->type === 'country' && $option->countryCode === strtoupper($country)) {
                return $option;
            }
        }

        return null;
    }

    /** A province or city of the country with exactly this name; never the bare country. */
    private function place(string $name, string $country): ?TikTokOption
    {
        $name = mb_strtolower($name);
        foreach ($this->locationOptions() as $option) {
            if ($option->type !== 'country' && $option->countryCode === strtoupper($country) && mb_strtolower($option->name) === $name) {
                return $option;
            }
        }

        return null;
    }

    /**
     * @return list<TikTokOption>
     */
    private function locationOptions(): array
    {
        return $this->locationOptions ??= $this->targeting->locations();
    }

    /**
     * The project language among TikTok's languages.
     *
     * @return list<array<string, mixed>>
     */
    private function languages(string $language): array
    {
        $code = strtolower($language);
        if (! isset($this->languageCache[$code])) {
            $this->languageCache[$code] = [];
            foreach ($this->targeting->languages() as $option) {
                if (strtolower($option->id) === $code) {
                    $this->languageCache[$code] = [TikTokOptionValidator::item($option, $code, 'exact')];
                    break;
                }
            }
        }

        return $this->languageCache[$code];
    }

    public static function typeLabel(string $type): string
    {
        return match ($type) {
            'interest' => 'interest category',
            'video_interaction' => 'video interaction category',
            'creator_interaction' => 'creator interaction category',
            default => 'targeting option',
        };
    }

    /**
     * @return list<string>
     */
    private static function strings(mixed $value): array
    {
        return array_values(array_filter(
            array_map(static fn (mixed $v): string => is_scalar($v) ? trim((string) $v) : '', is_array($value) ? $value : []),
            static fn (string $v): bool => $v !== '',
        ));
    }
}
