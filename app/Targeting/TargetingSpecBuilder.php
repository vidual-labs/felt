<?php

declare(strict_types=1);

namespace App\Targeting;

use App\Audiences\CustomerAudiencePlanner;
use App\Enums\DataClassification;
use App\Enums\Platform;
use App\Enums\SignalKind;
use App\Enums\SourceStatus;
use App\Enums\SpecialAdCategory;
use App\Enums\WarningCode;
use App\Enums\WarningSeverity;
use App\Llm\StructuredOutput;
use App\Models\Persona;
use App\Models\PersonaAttribute;
use App\Models\Project;
use App\Models\Signal;
use App\Models\Source;
use App\Models\TargetingSpec;
use App\Personas\PersonaRefiner;
use App\Support\Region;
use App\Support\RuntimeMode;
use Illuminate\Support\Str;

/**
 * Builds a new targeting spec version for a project:
 * model draft per persona ► validated Meta, Google, LinkedIn and TikTok blocks ► negative persona exclusions
 * ► special ad category restrictions ► reach estimates ► overlap analysis ► schema-validated write.
 */
final class TargetingSpecBuilder
{
    public function __construct(
        private readonly StructuredOutput $llm,
        private readonly MetaSpecBuilder $meta,
        private readonly GoogleSpecBuilder $google,
        private readonly LinkedInSpecBuilder $linkedIn,
        private readonly TikTokSpecBuilder $tikTok,
        private readonly ReachChecker $reach,
        private readonly SpecialAdCategoryDetector $categories,
        private readonly SpecialAdCategoryPolicy $policy,
        private readonly PersonaOverlapAnalyzer $overlap,
        private readonly PlatformRecommender $platforms,
        private readonly TargetingSpecWriter $writer,
        private readonly RuntimeMode $runtime,
        private readonly PersonaRefiner $refiner,
        private readonly CustomerAudiencePlanner $audiences,
    ) {}

    public function build(Project $project): TargetingSpec
    {
        $warnings = new WarningBag;
        $categories = $this->categories->detect($project);
        $this->categoryWarnings($categories, $warnings);
        $this->sourceWarnings($project, $warnings);

        $keywordIdeas = $project->signals()
            ->where('kind', SignalKind::Keyword)
            ->where('classification', DataClassification::Public)
            ->get()
            ->map(static fn (Signal $s): array => ['text' => $s->title, 'avg_monthly_searches' => (int) ($s->data['avg_monthly_searches'] ?? 0)])
            ->values()
            ->all();

        $withLinkedIn = $this->linkedInFor($project, $categories, $warnings);
        $withTikTok = $this->tikTokFor($project, $categories, $warnings);
        $primary = $this->platforms->primary($project, $withLinkedIn);
        $personas = $project->personas()->with('personaAttributes')->get();

        $specPersonas = [];
        $contributions = ['meta_interests' => [], 'meta_behaviors' => [], 'google_negative_keywords' => [], 'linkedin' => []];
        // Exclusions drawn from a briefing-enriched negative persona are confidential-derived, too.
        $contributionClassification = DataClassification::Public;

        foreach ($personas as $persona) {
            $classification = DataClassification::highest(
                ...$persona->personaAttributes->map(static fn (PersonaAttribute $a): DataClassification => $a->classification)->all(),
            );

            // Personas enriched from the confidential briefing are drafted by the local model only.
            $draft = $this->llm->generate('targeting_draft', [
                'language' => $project->language,
                'project' => $this->projectContext($project),
                'persona' => $this->personaContext($persona),
                'special_ad_categories' => array_map(static fn (SpecialAdCategory $c): string => $c->value, $categories),
                'keyword_ideas' => array_slice($keywordIdeas, 0, 30),
                'linkedin' => $withLinkedIn ? 'requested' : 'not requested for this project',
                'tiktok' => $withTikTok ? 'requested' : 'not requested for this project',
            ], $classification)->data;
            $linkedInDraft = $withLinkedIn && is_array($draft['linkedin'] ?? null) ? (array) $draft['linkedin'] : null;

            if ($persona->isNegative()) {
                $interests = $this->meta->validated(array_values((array) $draft['meta']['exclusion_terms']), 'interests', $persona, $warnings);
                $negatives = $this->google->negatives((array) $draft['google']['negative_keywords']);
                $linkedInExclusions = $linkedInDraft !== null ? $this->linkedIn->exclusionContributions($persona, $linkedInDraft, $warnings) : [];
                $contributions['meta_interests'] = array_merge($contributions['meta_interests'], $interests);
                $contributions['google_negative_keywords'] = array_merge($contributions['google_negative_keywords'], $negatives);
                $contributions['linkedin'] = array_merge($contributions['linkedin'], $linkedInExclusions);
                if ($interests !== [] || $negatives !== [] || $linkedInExclusions !== []) {
                    $contributionClassification = DataClassification::highest($contributionClassification, $classification);
                }

                $specPersonas[] = $this->personaEntry($persona, $classification, null, null, null, null, null, [
                    'meta_interests' => $interests,
                    'meta_behaviors' => [],
                    'google_negative_keywords' => $negatives,
                    'linkedin' => $linkedInExclusions,
                ]);

                continue;
            }

            $meta = $this->meta->build($project, $persona, (array) $draft['meta'], $warnings);
            $specPersonas[] = $this->personaEntry(
                $persona,
                $classification,
                $primary,
                $meta,
                $this->google->build($project, $persona, (array) $draft['google'], $warnings),
                $linkedInDraft !== null ? $this->linkedIn->build($project, $persona, $linkedInDraft, $warnings) : null,
                // Without a TikTok draft the block still gets locations, language, age and gender (broad targeting).
                $withTikTok ? $this->tikTok->build($project, $persona, is_array($draft['tiktok'] ?? null) ? (array) $draft['tiktok'] : [], $meta, $warnings) : null,
                null,
            );

            if ($persona->isHypothesisHeavy()) {
                $warnings->add(WarningCode::HypothesisHeavy, WarningSeverity::Info, sprintf('Most attributes of "%s" are hypotheses. Verify them with the client before scaling budget.', $persona->name), null, $persona->public_id);
            }
        }

        foreach ($specPersonas as $i => $entry) {
            if ($entry['is_negative']) {
                continue;
            }
            $persona = $personas->firstWhere('public_id', $entry['id']);
            if (is_array($entry['linkedin'])) {
                $entry['linkedin'] = $this->linkedIn->applyExclusions($entry['linkedin'], $contributions['linkedin']);
                if ($contributions['linkedin'] !== []) {
                    $entry['classification'] = DataClassification::highest(DataClassification::from($entry['classification']), $contributionClassification)->value;
                }
                if ($persona instanceof Persona) {
                    $entry['linkedin']['audience_count'] = $this->linkedIn->checkAudience($project, $persona, $entry['linkedin'], $warnings);
                }
            }
            if (is_array($entry['tiktok'])) {
                $entry['tiktok'] = $this->tikTok->applyCategories($entry['tiktok'], $categories);
                if ($persona instanceof Persona) {
                    $entry['tiktok']['audience_size'] = $this->tikTok->checkAudience($project, $persona, $entry['tiktok'], $warnings);
                }
            }
            if ($entry['meta'] === null || $entry['google'] === null) {
                $specPersonas[$i] = $entry;

                continue;
            }
            $entry['meta'] = $this->applyExclusions($entry['meta'], $contributions['meta_interests']);
            $entry['google']['negative_keywords'] = $this->mergeNegatives($entry['google'], $contributions['google_negative_keywords']);
            $entry['meta'] = $this->policy->apply($entry['meta'], $categories);
            $entry['classification'] = DataClassification::highest(DataClassification::from($entry['classification']), $contributionClassification)->value;
            // A lookalike seed sized from the imported customer data is confidential-derived as well.
            foreach ((array) $entry['meta']['lookalikes'] as $lookalike) {
                if (str_contains((string) $lookalike['seed_source'], 'imported customer data')) {
                    $entry['classification'] = DataClassification::ClientConfidential->value;
                }
            }

            if ($persona instanceof Persona) {
                $entry['meta']['reach_estimate'] = $this->reach->check($project, $persona, $entry['meta'], $warnings);
            }
            $specPersonas[$i] = $entry;
        }

        $this->overlap->analyze($specPersonas, $warnings);

        $spec = [
            'schema_version' => (string) config('felt.spec_schema_version'),
            'spec_version' => 1, // replaced by the writer
            'generated_at' => now()->toIso8601String(),
            'generator' => ['name' => 'felt', 'version' => (string) config('felt.version')],
            'provenance' => $this->runtime->provenance(),
            'project' => [
                'id' => $project->public_id,
                'client_name' => $project->client_name,
                'website' => $project->website,
                'language' => $project->language,
                'regions' => array_map(static fn (Region $r): array => $r->toArray(), $project->regionList()),
                'dimensions' => $project->dimensions(),
            ],
            'special_ad_categories' => array_map(static fn (SpecialAdCategory $c): string => $c->value, $categories),
            'personas' => $specPersonas,
            'custom_audiences' => $this->audiences->specBlock($project, $specPersonas, $withLinkedIn, $withTikTok, $categories, $warnings),
            'warnings' => [],
        ];

        return $this->writer->write($project, $spec, $warnings);
    }

    /**
     * @param  array<string, mixed>|null  $meta
     * @param  array<string, mixed>|null  $google
     * @param  array<string, mixed>|null  $linkedin
     * @param  array<string, mixed>|null  $tiktok
     * @param  array<string, mixed>|null  $contributions
     * @return array<string, mixed>
     */
    private function personaEntry(Persona $persona, DataClassification $classification, ?Platform $primary, ?array $meta, ?array $google, ?array $linkedin, ?array $tiktok, ?array $contributions): array
    {
        return [
            'id' => $persona->public_id,
            'type' => $persona->type->value,
            'name' => $persona->name,
            'headline' => $persona->headline,
            'summary' => $persona->summary,
            'is_negative' => $persona->isNegative(),
            'primary_platform' => $primary?->value,
            'classification' => $classification->value,
            'evidence' => $persona->evidenceCounts(),
            'meta' => $meta,
            'google' => $google,
            'linkedin' => $linkedin,
            'tiktok' => $tiktok,
            'exclusion_contributions' => $contributions,
        ];
    }

    /**
     * Add the negative persona's validated exclusions, never excluding what the persona targets.
     *
     * @param  array<string, mixed>  $meta
     * @param  list<array<string, mixed>>  $exclusions
     * @return array<string, mixed>
     */
    private function applyExclusions(array $meta, array $exclusions): array
    {
        $targeted = array_column(array_merge($meta['interests'], $meta['behaviors']), 'id');
        $existing = array_column($meta['exclusions']['interests'], 'id');

        foreach ($exclusions as $item) {
            if (! in_array($item['id'], $targeted, true) && ! in_array($item['id'], $existing, true)) {
                $meta['exclusions']['interests'][] = $item;
                $existing[] = $item['id'];
            }
        }

        return $meta;
    }

    /**
     * @param  array<string, mixed>  $google
     * @param  list<array{text: string, match_type: string}>  $negatives
     * @return list<array{text: string, match_type: string}>
     */
    private function mergeNegatives(array $google, array $negatives): array
    {
        $keywords = array_column($google['keywords'], 'text');
        $merged = [];
        foreach (array_merge($google['negative_keywords'], $negatives) as $negative) {
            // Never block a keyword the persona bids on.
            $blocksOwnKeyword = false;
            foreach ($keywords as $keyword) {
                if (str_contains(' '.$keyword.' ', ' '.$negative['text'].' ')) {
                    $blocksOwnKeyword = true;
                    break;
                }
            }
            if (! $blocksOwnKeyword) {
                $merged[$negative['text']] = $negative;
            }
        }

        return array_values($merged);
    }

    /**
     * Whether this spec gets LinkedIn targeting. A business or recruiting project on an install without
     * LinkedIn access gets a warning instead of invented LinkedIn data.
     *
     * @param  list<SpecialAdCategory>  $categories
     */
    private function linkedInFor(Project $project, array $categories, WarningBag $warnings): bool
    {
        if (! $this->platforms->includesLinkedIn($project)) {
            return false;
        }

        if (! $this->runtime->linkedInUsable()) {
            $warnings->add(
                WarningCode::LinkedInNotConfigured,
                WarningSeverity::Warning,
                'LinkedIn targeting was not built: no LinkedIn Marketing API access is configured (LINKEDIN_ACCESS_TOKEN or LINKEDIN_CLIENT_ID, LINKEDIN_CLIENT_SECRET and LINKEDIN_REFRESH_TOKEN).',
                Platform::LinkedIn,
            );

            return false;
        }

        foreach ($categories as $category) {
            $warnings->add(
                WarningCode::SpecialAdCategory,
                WarningSeverity::Info,
                sprintf('LinkedIn has no "%s" category to declare. Review LinkedIn\'s advertising policies for it; felt never targets age or gender on LinkedIn.', $category->label()),
                Platform::LinkedIn,
                null,
                ['category' => $category->value],
            );
        }

        return true;
    }

    /**
     * Whether this spec gets TikTok targeting: consumer, non-profit and recruiting projects on an install
     * with TikTok access. TikTok does not allow political ads, so a project in that category gets none.
     *
     * @param  list<SpecialAdCategory>  $categories
     */
    private function tikTokFor(Project $project, array $categories, WarningBag $warnings): bool
    {
        if (! $this->platforms->includesTikTok($project)) {
            return false;
        }

        if (in_array(SpecialAdCategory::SocialIssuesPolitics, $categories, true)) {
            $warnings->add(
                WarningCode::TikTokNotAllowed,
                WarningSeverity::Critical,
                'TikTok targeting was not built: TikTok does not allow ads about social issues, elections or politics.',
                Platform::TikTok,
                null,
                ['category' => SpecialAdCategory::SocialIssuesPolitics->value],
            );

            return false;
        }

        if (! $this->runtime->tikTokUsable()) {
            $warnings->add(
                WarningCode::TikTokNotConfigured,
                WarningSeverity::Warning,
                'TikTok targeting was not built: no TikTok API for Business access is configured (TIKTOK_ACCESS_TOKEN and TIKTOK_ADVERTISER_ID).',
                Platform::TikTok,
            );

            return false;
        }

        return true;
    }

    /**
     * @param  list<SpecialAdCategory>  $categories
     */
    private function categoryWarnings(array $categories, WarningBag $warnings): void
    {
        foreach ($categories as $category) {
            $warnings->add(
                WarningCode::SpecialAdCategory,
                WarningSeverity::Critical,
                $category->restrictsDetailedTargeting()
                    ? sprintf('Meta special ad category "%s": declare it on the campaign. Age, gender, postal code, exclusion and lookalike targeting are restricted; the spec has been adjusted.', $category->label())
                    : sprintf('Meta special ad category "%s": declare it on the campaign, complete advertiser authorisation and add a "Paid for by" disclaimer.', $category->label()),
                Platform::Meta,
                null,
                ['category' => $category->value],
            );
        }
    }

    private function customerWarnings(Project $project, WarningBag $warnings): void
    {
        $project->unsetRelation('customerImport');
        $customers = $project->readyCustomerImport();
        if ($customers === null || $customers->aggregates === null) {
            return;
        }

        if ($this->refiner->skipsCustomerData($project)) {
            $warnings->add(
                WarningCode::CustomerDataStatisticsOnly,
                WarningSeverity::Warning,
                'Customer data is used as statistics only (lookalike seed size, customer regions): no local model is configured (LOCAL_LLM_BASE_URL), and customer data is never sent to the cloud model. Personas were not refined with it and segments were not matched.',
            );
        }

        $fields = collect($customers->aggregates['fields']);
        $location = $fields->firstWhere('key', 'postal_region') ?? $fields->firstWhere('key', 'city') ?? $fields->firstWhere('key', 'country');
        if (is_array($location) && ($location['buckets'] ?? []) !== []) {
            $parts = array_map(
                static fn (array $b): string => sprintf('%d%% in %s', (int) round($b['share'] * 100), $b['value']),
                array_slice((array) $location['buckets'], 0, 4),
            );
            $warnings->add(
                WarningCode::CustomerRegions,
                WarningSeverity::Info,
                sprintf('Customer data (%s): %s. Check that the target regions cover where customers actually are.', strtolower((string) $location['label']), implode(', ', $parts)),
            );
        }

        foreach ($customers->segmentList() as $segment) {
            if (($segment['coverage'] ?? null) !== 'not_covered') {
                continue;
            }
            $warnings->add(
                WarningCode::CustomerSegmentNotCovered,
                WarningSeverity::Info,
                sprintf(
                    '%s (%d%% of customers%s) is not described by any persona. Consider it for a separate campaign or persona.',
                    $segment['name'],
                    (int) round((float) $segment['share'] * 100),
                    $segment['traits'] !== [] ? ': '.implode('; ', array_slice((array) $segment['traits'], 0, 2)) : '',
                ),
            );
        }
    }

    private function sourceWarnings(Project $project, WarningBag $warnings): void
    {
        $this->customerWarnings($project, $warnings);

        if ($this->refiner->skipsBriefing($project)) {
            $warnings->add(
                WarningCode::BriefingNotUsed,
                WarningSeverity::Warning,
                'The confidential briefing was not used: no local model is configured (LOCAL_LLM_BASE_URL), and it is never sent to the cloud model. Personas are based on public research only.',
            );
        }

        foreach ($project->sources()->where('status', SourceStatus::Failed)->get() as $source) {
            /** @var Source $source */
            $warnings->add(
                WarningCode::SourceFailed,
                WarningSeverity::Warning,
                sprintf('Research source "%s" failed; findings from it are missing.', $source->label()),
                null,
                null,
                ['error' => Str::limit((string) $source->error, 300)],
            );
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function projectContext(Project $project): array
    {
        return [
            'client_name' => $project->client_name,
            'offer_description' => $project->offer_description,
            'regions' => array_map(static fn (Region $r): string => $r->describe(), $project->regionList()),
            'dimensions' => $project->dimensions(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function personaContext(Persona $persona): array
    {
        return [
            'type' => $persona->type->value,
            'position' => $persona->position,
            'name' => $persona->name,
            'headline' => $persona->headline,
            'summary' => $persona->summary,
            'attributes' => $persona->personaAttributes->map(static fn (PersonaAttribute $a): array => [
                'category' => $a->category,
                'label' => $a->label,
                'value' => $a->value,
                'evidence_level' => $a->evidence_level->value,
            ])->values()->all(),
        ];
    }
}
