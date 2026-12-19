<?php

declare(strict_types=1);

namespace App\Targeting;

use App\Audiences\CustomerAudiencePlanner;
use App\Connectors\Contracts\MetaTargeting;
use App\Enums\CampaignGoal;
use App\Enums\PersonaType;
use App\Enums\Platform;
use App\Enums\WarningCode;
use App\Enums\WarningSeverity;
use App\Models\Persona;
use App\Models\Project;
use App\Support\Region;

/**
 * Turns a model draft into a Meta block with validated interests, locations and locales.
 */
final class MetaSpecBuilder
{
    /** Start of the seed source of the lookalike built on the whole customer list. */
    public const ALL_CUSTOMERS_SEED = 'Customer list: all customers';

    /** @var array<string, list<array{key: int, name: string}>> */
    private array $localeCache = [];

    public function __construct(
        private readonly MetaInterestValidator $validator,
        private readonly MetaTargeting $targeting,
        private readonly CustomerAudiencePlanner $audiences,
    ) {}

    /**
     * @param  array<string, mixed>  $draft  the "meta" part of the targeting draft
     * @return array<string, mixed>
     */
    public function build(Project $project, Persona $persona, array $draft, WarningBag $warnings): array
    {
        $interests = $this->validated(self::strings($draft['interest_terms'] ?? []), 'interests', $persona, $warnings);
        $behaviors = $this->validated(self::strings($draft['behavior_terms'] ?? []), 'behaviors', $persona, $warnings);
        $excluded = $this->validated(self::strings($draft['exclusion_terms'] ?? []), 'interests', $persona, $warnings);

        $ageMin = max(18, min(65, (int) $draft['age_min']));
        $ageMax = max($ageMin, min(65, (int) $draft['age_max']));

        $genders = [];
        if ((bool) $draft['gender_relevant']) {
            foreach ((array) $draft['genders'] as $gender) {
                $genders[] = $gender === 'male' ? 1 : 2;
            }
        }

        $lookalikes = [];
        $minSeed = (int) config('felt.lookalike_min_seed_size');
        foreach ($this->lookalikeDrafts($project, $persona, array_values((array) $draft['lookalikes'])) as $lookalike) {
            $tooSmall = (int) $lookalike['estimated_seed_size'] < $minSeed;
            if ($tooSmall) {
                $warnings->add(
                    WarningCode::LookalikeSeedTooSmall,
                    WarningSeverity::Warning,
                    sprintf('Lookalike seed "%s" is estimated at %s people. Meta needs at least 100 from one country and works best with 1,000–50,000; consider a broader seed.', $lookalike['seed_source'], number_format((int) $lookalike['estimated_seed_size'])),
                    Platform::Meta,
                    $persona->public_id,
                );
            }
            $lookalikes[] = [
                'seed_source' => (string) $lookalike['seed_source'],
                'percentage_tier' => (string) $lookalike['percentage_tier'],
                'rationale' => (string) $lookalike['rationale'],
                'estimated_seed_size' => (int) $lookalike['estimated_seed_size'],
                'seed_size_warning' => $tooSmall,
            ];
        }

        return [
            'age_min' => $ageMin,
            'age_max' => $ageMax,
            'genders' => array_values(array_unique($genders)),
            'gender_rationale' => (string) $draft['gender_rationale'],
            'geo_locations' => $this->geoLocations($project),
            'locales' => $this->locales($project->language),
            'interests' => $interests,
            'behaviors' => $behaviors,
            'exclusions' => [
                'interests' => $excluded,
                'behaviors' => [],
                'custom_audiences' => $this->customAudienceExclusions($project, $persona),
            ],
            'placements' => [
                'mode' => (string) $draft['placements']['mode'],
                'publisher_platforms' => array_values((array) $draft['placements']['publisher_platforms']),
                'rationale' => (string) $draft['placements']['rationale'],
            ],
            'audience_strategy' => [
                'recommendation' => (string) $draft['audience_strategy']['recommendation'],
                'rationale' => (string) $draft['audience_strategy']['rationale'],
            ],
            'custom_audience_seeds' => array_map(static fn (array $s): array => [
                'source' => (string) $s['source'],
                'description' => (string) $s['description'],
                'retention_days' => (int) $s['retention_days'],
            ], array_values((array) $draft['custom_audience_seeds'])),
            'lookalikes' => $lookalikes,
            'reach_estimate' => ['lower' => null, 'upper' => null, 'status' => 'unavailable'],
            'restrictions_applied' => [],
        ];
    }

    /**
     * With imported customer data the size of a customer-list seed is known, not estimated: model seeds
     * built on the customer list are replaced by one with the real count. Acquisition personas get it
     * even when the model did not suggest one.
     *
     * @param  list<mixed>  $drafts
     * @return list<array<string, mixed>>
     */
    private function lookalikeDrafts(Project $project, Persona $persona, array $drafts): array
    {
        $drafts = array_values(array_filter($drafts, 'is_array'));
        $customers = $project->readyCustomerImport();
        if ($customers === null || $persona->type === PersonaType::Negative) {
            return $drafts;
        }

        $customerSeeds = array_filter($drafts, static fn (array $d): bool => self::isCustomerSeed((string) ($d['seed_source'] ?? '')));
        $acquisition = in_array($project->campaign_goal, [CampaignGoal::Sales, CampaignGoal::Leads, CampaignGoal::AppInstalls], true);
        if ($customerSeeds === [] && ! $acquisition) {
            return $drafts;
        }

        $first = reset($customerSeeds);
        $segmentList = $this->audiences->segmentListFor($customers, $persona);
        $seed = $segmentList !== null
            ? [
                'seed_source' => sprintf('Customer list: %s (%s customers in the imported customer data, list "%s")', $segmentList['name'], number_format($segmentList['customers']), $segmentList['id']),
                'rationale' => 'Built from the customer segment this persona stands for; upload the hashed segment list in Ads Manager. Size taken from the imported data.',
                'estimated_seed_size' => $segmentList['customers'],
            ]
            : [
                'seed_source' => sprintf('%s (%s customers in the imported customer data, list "%s")', self::ALL_CUSTOMERS_SEED, number_format((int) $customers->row_count), CustomerAudiencePlanner::ALL),
                'rationale' => 'Built from the client\'s actual customers; upload the hashed list in Ads Manager. Size taken from the imported data.',
                'estimated_seed_size' => (int) $customers->row_count,
            ];
        $seed['percentage_tier'] = is_array($first) ? (string) $first['percentage_tier'] : '1%';

        return [$seed, ...array_values(array_filter($drafts, static fn (array $d): bool => ! self::isCustomerSeed((string) ($d['seed_source'] ?? ''))))];
    }

    public static function isCustomerSeed(string $source): bool
    {
        return preg_match('/customer|kunde|käufer|kaeufer|buyer|purchaser|client list|crm/i', $source) === 1;
    }

    /**
     * Acquisition campaigns should not pay for people who already buy. Only suggested when the goal is
     * acquisition and the persona is not itself the existing-customer audience.
     *
     * @return list<string>
     */
    private function customAudienceExclusions(Project $project, Persona $persona): array
    {
        $acquisition = in_array($project->campaign_goal, [CampaignGoal::Sales, CampaignGoal::Leads, CampaignGoal::AppInstalls], true);

        if (! $acquisition || in_array($persona->type, [PersonaType::ExistingCustomer, PersonaType::Negative], true)) {
            return [];
        }

        return [sprintf('Customer list of existing customers (list "%s", hashed upload in Ads Manager)', CustomerAudiencePlanner::ALL)];
    }

    /**
     * Validate terms and record what happened to each of them.
     *
     * @param  list<string>  $terms
     * @param  'interests'|'behaviors'  $type
     * @return list<array<string, mixed>>
     */
    public function validated(array $terms, string $type, Persona $persona, WarningBag $warnings): array
    {
        $result = $this->validator->validate(array_values(array_map('strval', $terms)), $type);

        foreach ($result['events'] as $event) {
            match ($event['outcome']) {
                'replaced' => $warnings->add(
                    WarningCode::InterestReplaced,
                    WarningSeverity::Info,
                    sprintf('"%s" is not a Meta targeting option; replaced by the closest real option "%s".', $event['term'], $event['replacement'] ?? ''),
                    Platform::Meta,
                    $persona->public_id,
                    $event,
                ),
                'dropped' => $warnings->add(
                    WarningCode::InterestDropped,
                    WarningSeverity::Warning,
                    sprintf('"%s" does not exist as a Meta targeting option and was dropped.', $event['term']),
                    Platform::Meta,
                    $persona->public_id,
                    $event,
                ),
                'sensitive' => $warnings->add(
                    WarningCode::SensitiveAttributeExcluded,
                    WarningSeverity::Critical,
                    sprintf('"%s" would target people by %s. Sensitive segments are not allowed and were excluded.', $event['replacement'] ?? $event['term'], SensitiveAttributeGuard::label($event['category'] ?? '')),
                    Platform::Meta,
                    $persona->public_id,
                    $event,
                ),
                default => null,
            };
        }

        return $result['items'];
    }

    /**
     * @return array{countries: list<string>, custom_locations: list<array<string, mixed>>, zips: list<array{key: string, name: string}>, unresolved: list<string>}
     */
    private function geoLocations(Project $project): array
    {
        $geo = ['countries' => [], 'custom_locations' => [], 'zips' => [], 'unresolved' => []];

        foreach ($project->regionList() as $region) {
            match (true) {
                $region->type === 'country' => $geo['countries'][] = $region->country,
                $region->type === 'postal_codes' => $geo['zips'] = array_merge($geo['zips'], array_map(
                    static fn (string $zip): array => ['key' => $region->country.':'.$zip, 'name' => $zip],
                    $region->postalCodes,
                )),
                $region->latitude !== null && $region->longitude !== null => $geo['custom_locations'][] = [
                    'name' => $region->label,
                    'latitude' => $region->latitude,
                    'longitude' => $region->longitude,
                    'radius' => (float) ($region->radiusKm ?? ($region->type === 'region' ? 50 : 15)),
                    'distance_unit' => 'kilometer',
                ],
                default => $geo['unresolved'][] = $this->unresolved($region),
            };
        }

        // A region without coordinates still needs a country so the spec is usable.
        if ($geo['countries'] === [] && $geo['custom_locations'] === [] && $geo['zips'] === []) {
            $geo['countries'] = $project->countries();
        }

        $geo['countries'] = array_values(array_unique($geo['countries']));

        return $geo;
    }

    private function unresolved(Region $region): string
    {
        return $region->label.', '.$region->country;
    }

    /**
     * @return list<array{key: int, name: string}>
     */
    private function locales(string $language): array
    {
        $name = Locale::languageName($language);

        return array_slice($this->localeCache[$name] ??= $this->targeting->locales($name), 0, 2);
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
