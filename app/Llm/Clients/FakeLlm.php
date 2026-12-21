<?php

declare(strict_types=1);

namespace App\Llm\Clients;

use App\Enums\DataClassification;
use App\Fakes\FakeCatalog;
use App\Fakes\FakeLinkedInCatalog;
use App\Fakes\FakeTikTokCatalog;
use App\Llm\Exceptions\ClassificationViolation;
use App\Llm\Exceptions\LlmException;
use App\Llm\LlmClient;
use App\Llm\LlmRequest;
use App\Llm\LlmResponse;
use Illuminate\Support\Str;

/**
 * Deterministic stand-in for a language model. Builds plausible answers from the structured
 * request context so the full pipeline (and the demo) runs without any model.
 *
 * Instantiated twice: once in the cloud slot (behaves like a cloud client, including the
 * classification guard) and once in the local slot.
 */
final class FakeLlm implements LlmClient
{
    /** @var list<array{purpose: string, classification: DataClassification}> */
    public array $calls = [];

    public function __construct(private readonly bool $cloud) {}

    public function name(): string
    {
        return $this->cloud ? 'fake-cloud' : 'fake-local';
    }

    public function isCloud(): bool
    {
        return $this->cloud;
    }

    public function supportsWebSearch(): bool
    {
        return $this->cloud;
    }

    public function isFake(): bool
    {
        return true;
    }

    public function complete(LlmRequest $request): LlmResponse
    {
        if ($this->cloud && $request->classification !== DataClassification::Public) {
            throw ClassificationViolation::cloud($this->name());
        }

        $this->calls[] = ['purpose' => $request->purpose, 'classification' => $request->classification];
        $context = $request->context;

        $data = match ($request->purpose) {
            'website_signals' => $this->websiteSignals($context),
            'web_research' => $this->webResearch($context),
            'persona_generation' => $this->personas($context),
            'persona_refinement' => $this->refinement($context),
            'targeting_draft' => $this->targeting($context),
            default => throw new LlmException("The fake model has no responder for [{$request->purpose}]."),
        };

        $citations = [];
        if ($request->webSearch) {
            foreach ($data['signals'] ?? [] as $signal) {
                $citations[] = ['url' => $signal['source_url'], 'title' => $signal['title']];
            }
        }

        return new LlmResponse(
            text: (string) json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            driver: $this->name(),
            citations: $citations,
        );
    }

    /**
     * @param  array<string, mixed>  $context
     * @return array{signals: list<array<string, mixed>>}
     */
    private function websiteSignals(array $context): array
    {
        $offer = (string) ($context['offer_description'] ?? '');
        $sentences = $this->sentences($offer);
        $signals = [];

        foreach ((array) ($context['pages'] ?? []) as $i => $page) {
            $url = (string) ($page['url'] ?? 'https://example.invalid');
            $signals[] = [
                'kind' => $i === 0 ? 'offer' : ($i === 1 ? 'motivation' : 'objection'),
                'title' => Str::limit((string) ($page['title'] ?? 'Website page'), 190),
                'content' => Str::limit(($sentences[$i] ?? $offer).' '.((string) ($page['description'] ?? '')), 1400),
                'source_url' => $url,
                'weight' => $i === 0 ? 0.9 : 0.6,
            ];
            foreach (array_slice((array) ($page['headings'] ?? []), 1, 1) as $heading) {
                $signals[] = [
                    'kind' => 'audience',
                    'title' => Str::limit('Website addresses visitors with "'.$heading.'"', 190),
                    'content' => 'Heading on '.$url.': "'.$heading.'". Suggests the page speaks to people comparing providers.',
                    'source_url' => $url,
                    'weight' => 0.4,
                ];
            }
        }

        return ['signals' => $signals];
    }

    /**
     * @param  array<string, mixed>  $context
     * @return array{signals: list<array<string, mixed>>}
     */
    private function webResearch(array $context): array
    {
        $client = (string) ($context['client_name'] ?? 'the client');
        $regions = (string) ($context['regions'] ?? 'the target region');
        $topicName = FakeCatalog::detectTopic($client.' '.($context['offer_description'] ?? ''));
        $topic = FakeCatalog::topic($topicName);
        $base = 'https://research.fake.felt.invalid/'.Str::slug($topicName);

        $signals = [];
        foreach ($topic['motivations'] as $i => $motivation) {
            $signals[] = $this->signal('motivation', $motivation, "Market reports and forum discussions for {$regions} repeatedly mention: {$motivation}.", "{$base}/motivation-".($i + 1), 0.7);
        }
        foreach ($topic['pain_points'] as $i => $pain) {
            $signals[] = $this->signal('pain_point', $pain, "Recurring complaint in comparable offers: {$pain}.", "{$base}/pain-".($i + 1), 0.6);
        }
        foreach (array_slice($topic['channels'], 0, 3) as $i => $channel) {
            $signals[] = $this->signal('channel', "Audience is reachable via {$channel}", "{$channel} is named as a main discovery channel for this kind of offer.", "{$base}/channel-".($i + 1), 0.5);
        }
        $signals[] = $this->signal('audience', 'Core audience of comparable offers', "Comparable providers in {$regions} mainly address an audience with a clear interest in the category and a medium to high willingness to pay.", "{$base}/audience", 0.6);
        $signals[] = $this->signal('demographic', 'Age focus of the category', 'Industry sources place the core audience between 25 and 54 years.', "{$base}/demographics", 0.5);
        $signals[] = $this->signal('trend', 'Category demand is stable with seasonal peaks', 'Search interest peaks in autumn and before holidays; demand is otherwise stable.', "{$base}/trend", 0.4);

        return ['signals' => $signals];
    }

    /**
     * @param  array<string, mixed>  $context
     * @return array{personas: list<array<string, mixed>>}
     */
    private function personas(array $context): array
    {
        $project = (array) ($context['project'] ?? []);
        $topic = FakeCatalog::topic(FakeCatalog::detectTopic(($project['client_name'] ?? '').' '.($project['offer_description'] ?? '')));

        /** @var array<string, list<array<string, mixed>>> $byKind */
        $byKind = [];
        foreach ((array) ($context['signals'] ?? []) as $signal) {
            $byKind[(string) $signal['kind']][] = $signal;
        }

        $personas = [];
        foreach (array_values((array) ($context['persona_types'] ?? [])) as $index => $spec) {
            $type = (string) ($spec['type'] ?? 'buyer');
            $personas[] = $type === 'negative'
                ? $this->negativePersona($topic, $byKind, (array) ($project['dimensions'] ?? []))
                : $this->persona($type, $index, $topic, $byKind, $project);
        }

        return ['personas' => $personas];
    }

    /**
     * @param  array<string, mixed>  $topic
     * @param  array<string, list<array<string, mixed>>>  $byKind
     * @param  array<string, mixed>  $project
     * @return array<string, mixed>
     */
    private function persona(string $type, int $index, array $topic, array $byKind, array $project): array
    {
        $names = [
            'buyer' => ['Discerning Regular Lena', 'Curious Newcomer Jonas', 'Occasion Planner Miriam'],
            'decision_maker' => ['Managing Director Petra'],
            'user' => ['Operations Lead Murat'],
            'influencer' => ['Project Engineer Sophie'],
            'gatekeeper' => ['Purchasing Manager Klaus'],
            'applicant' => ['Experienced Professional Anna', 'Career Changer Tim'],
            'multiplier' => ['Connector Sabine'],
            'existing_customer' => ['Loyal Customer Markus'],
        ];
        $pool = $names[$type] ?? ['Persona'];
        $name = $pool[$index % count($pool)];

        [$ageMin, $ageMax] = $this->ageRange($type, $index);
        $attributes = [];

        $demographic = $byKind['demographic'][0] ?? null;
        $attributes[] = $this->attribute('demographics', 'Age', "{$ageMin}–{$ageMax}", $demographic !== null ? 'sourced' : 'hypothesis', $demographic !== null ? [(int) $demographic['id']] : [], $demographic !== null ? 'Age focus reported for the category.' : 'Assumed from the offer and price level.');

        if (in_array($type, ['decision_maker', 'user', 'influencer', 'gatekeeper'], true)) {
            $roles = [
                'decision_maker' => 'Owns budget and signs off investments; judges on ROI and risk.',
                'user' => 'Works with the solution daily; cares about reliability and ease of use.',
                'influencer' => 'Prepares the decision technically and shortlists providers.',
                'gatekeeper' => 'Controls supplier access, compares offers and terms.',
            ];
            $attributes[] = $this->attribute('job', 'Role in the buying center', $roles[$type], 'hypothesis', [], 'Typical role split for complex B2B purchases.');
        }
        if ($type === 'applicant') {
            $attributes[] = $this->attribute('job', 'Current situation', $index === 0 ? 'Employed in the field, open to a change for better conditions.' : 'Working in a related field and considering a career change.', 'hypothesis', [], 'To verify with the client\'s HR team.');
        }

        foreach ($this->pick($byKind['motivation'] ?? [], $index, 2) as $signal) {
            $attributes[] = $this->attribute('goals', 'Goal', (string) $signal['title'], 'sourced', [(int) $signal['id']], 'Mentioned in research.');
        }
        $pains = array_merge($byKind['pain_point'] ?? [], $byKind['review'] ?? []);
        foreach ($this->pick($pains, $index, 2) as $signal) {
            $attributes[] = $this->attribute('pain_points', 'Pain point', Str::limit((string) $signal['title'], 200), 'sourced', [(int) $signal['id']], 'Recurring in reviews or research.');
        }

        $objection = $this->pick($byKind['objection'] ?? [], $index, 1)[0] ?? null;
        $attributes[] = $objection !== null
            ? $this->attribute('objections', 'Main objection', Str::limit((string) $objection['title'], 200), 'sourced', [(int) $objection['id']], 'Addressed on the website or in research.')
            : $this->attribute('objections', 'Main objection', 'Unsure whether the offer is worth the price.', 'hypothesis', [], 'Common objection, not yet backed by signals.');

        $audienceIds = array_map(static fn (array $s): int => (int) $s['id'], array_slice(array_merge($byKind['audience'] ?? [], $byKind['channel'] ?? []), 0, 2));
        $attributes[] = $this->attribute('interests', 'Interests', implode(', ', array_slice($topic['interest_terms'], 0, 4)), count($audienceIds) >= 2 ? 'plausible' : 'hypothesis', count($audienceIds) >= 2 ? $audienceIds : [], 'Derived from audience and channel signals.');

        $channel = $this->pick($byKind['channel'] ?? [], $index, 1)[0] ?? null;
        $attributes[] = $channel !== null
            ? $this->attribute('channels', 'Discovery channel', (string) $channel['title'], 'sourced', [(int) $channel['id']], 'Named as discovery channel.')
            : $this->attribute('channels', 'Discovery channel', implode(', ', array_slice($topic['channels'], 0, 2)), 'hypothesis', [], 'Typical channels for the category.');

        $keywords = $this->pick($byKind['keyword'] ?? [], $index, 3);
        $attributes[] = $keywords !== []
            ? $this->attribute('search_behavior', 'Searches for', implode(', ', array_map(static fn (array $s): string => (string) ($s['title']), $keywords)), 'sourced', array_map(static fn (array $s): int => (int) $s['id'], $keywords), 'Keyword Planner volumes.')
            : $this->attribute('search_behavior', 'Searches for', 'Category terms combined with the city name.', 'hypothesis', [], 'No keyword data available.');

        $attributes[] = $this->attribute('triggers', 'Buying trigger', $type === 'applicant' ? 'Frustration with the current shift plan or team.' : 'A specific occasion or a recommendation from someone they trust.', 'hypothesis', [], 'To verify with the client.');

        $regions = (array) ($project['regions'] ?? []);

        return [
            'type' => $type,
            'name' => $name,
            'headline' => Str::limit(sprintf('%s, %d–%d, %s', ucfirst(str_replace('_', ' ', $type)), $ageMin, $ageMax, (string) ($regions[0] ?? 'target region')), 150),
            'summary' => sprintf(
                '%s is part of the %s audience of %s. Motivated by "%s", held back by "%s".',
                $name,
                str_replace('_', ' ', $type),
                (string) ($project['client_name'] ?? 'the client'),
                (string) ($topic['motivations'][$index % count($topic['motivations'])]),
                (string) ($topic['pain_points'][$index % count($topic['pain_points'])]),
            ),
            'attributes' => $attributes,
        ];
    }

    /**
     * @param  array<string, mixed>  $topic
     * @param  array<string, list<array<string, mixed>>>  $byKind
     * @param  array<string, mixed>  $dimensions
     * @return array<string, mixed>
     */
    private function negativePersona(array $topic, array $byKind, array $dimensions): array
    {
        [$name, $headline, $summary] = match (true) {
            ($dimensions['campaign_goal'] ?? '') === 'recruiting' => [
                'Casual Job Browser Max',
                'Clicks on job ads without the required qualification',
                'Browses job ads out of curiosity or lacks the required qualification. Generates applications that cannot be considered. Exclude to keep cost per qualified applicant down.',
            ],
            in_array($dimensions['market_relationship'] ?? '', ['b2b', 'b2g'], true) => [
                'Student Researcher Lea',
                'Researches the topic for studies, not for a purchase',
                'Reads technical content for a thesis or job search. High engagement, no buying power. Exclude to keep lead quality high.',
            ],
            default => [
                'Deal Seeker Chris',
                'Looks like a buyer, but only reacts to discounts',
                'Clicks on ads and promotions but rarely converts at full price and does not fit the positioning. Exclude to protect budget.',
            ],
        };
        $evidence = array_slice(array_merge($byKind['review'] ?? [], $byKind['objection'] ?? []), 0, 2);
        $ids = array_map(static fn (array $s): int => (int) $s['id'], $evidence);

        return [
            'type' => 'negative',
            'name' => $name,
            'headline' => $headline,
            'summary' => $summary,
            'attributes' => [
                $this->attribute('demographics', 'Age', '18–30', 'hypothesis', [], 'Assumption, verify with past campaign data.'),
                $this->attribute('exclusion', 'Exclude interests', implode(', ', $topic['exclusion_terms']), count($ids) >= 2 ? 'plausible' : 'hypothesis', count($ids) >= 2 ? $ids : [], 'Price sensitivity appears in reviews.'),
                $this->attribute('exclusion', 'Exclude search intents', 'free, cheap, jobs, DIY', 'hypothesis', [], 'Typical low-intent searches.'),
                $this->attribute('goals', 'Goal', 'Get the lowest possible price or something for free.', 'hypothesis', [], 'Typical deal-seeker behavior.'),
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $context
     * @return array{attributes: list<array<string, mixed>>}
     */
    private function refinement(array $context): array
    {
        $briefing = (string) ($context['briefing'] ?? '');
        $sentences = $briefing === '(none)' ? [] : $this->sentences($briefing);
        $customers = (string) ($context['customers'] ?? '(none)');
        $customerLines = $customers === '(none)' ? [] : array_values(array_filter(array_slice(explode("\n", $customers), 1)));
        $personas = array_values((array) ($context['personas'] ?? []));
        $attributes = [];
        $positive = [];

        foreach ($personas as $index => $persona) {
            if (($persona['type'] ?? '') === 'negative') {
                continue;
            }
            $positive[] = $index;
            if ($sentences !== []) {
                $attributes[] = [
                    'persona_index' => $index,
                    'category' => 'goals',
                    'label' => 'From client briefing',
                    'value' => Str::limit($sentences[$index % count($sentences)], 300),
                    'rationale' => 'Stated in the confidential client briefing.',
                    'source' => 'briefing',
                ];
            }
        }

        // Customer data: one fact for the first positive persona; segment 0 matches it, the next
        // segments become new personas while there are slots, the rest stay uncovered.
        $matches = [];
        $new = [];
        if ($customerLines !== [] && $positive !== []) {
            $attributes[] = [
                'persona_index' => $positive[0],
                'category' => 'demographics',
                'label' => 'Customer base',
                'value' => Str::limit($customerLines[0], 300),
                'rationale' => 'Aggregated from the client\'s customer data.',
                'source' => 'customer_data',
            ];
            $slots = (int) ($context['new_persona_slots'] ?? 0);
            foreach (array_values((array) ($context['segments'] ?? [])) as $i => $segment) {
                $traits = array_values((array) ($segment['traits'] ?? []));
                if ($i === 0) {
                    $matches[] = ['segment_index' => (int) $segment['index'], 'persona_index' => $positive[0], 'rationale' => 'Largest customer group, closest to this persona.'];
                } elseif (count($new) < $slots) {
                    $matches[] = ['segment_index' => (int) $segment['index'], 'persona_index' => null, 'rationale' => 'No persona describes this group yet.'];
                    $new[] = [
                        'segment_index' => (int) $segment['index'],
                        'type' => 'existing_customer',
                        'name' => 'Customers like '.($segment['name'] ?? 'this segment'),
                        'headline' => Str::limit('Group of '.($segment['share_of_customers'] ?? 'some').' of current customers', 150, ''),
                        'summary' => Str::limit('Built from the customer data: '.implode('; ', $traits ?: ['shared purchase pattern']).'.', 1000),
                        'attributes' => array_map(static fn (string $trait): array => [
                            'category' => 'demographics', 'label' => 'Segment trait', 'value' => Str::limit($trait, 300),
                            'rationale' => 'Aggregated customer segment.', 'source' => 'customer_data',
                        ], array_slice(array_pad($traits, 3, 'Part of '.($segment['name'] ?? 'the segment')), 0, 6)),
                    ];
                } else {
                    $matches[] = ['segment_index' => (int) $segment['index'], 'persona_index' => null, 'rationale' => 'No persona describes this group yet.'];
                }
            }
        }

        return ['attributes' => $attributes, 'segment_matches' => $matches, 'new_personas' => $new];
    }

    /**
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>
     */
    private function targeting(array $context): array
    {
        $project = (array) ($context['project'] ?? []);
        $persona = (array) ($context['persona'] ?? []);
        $dimensions = (array) ($project['dimensions'] ?? []);
        $type = (string) ($persona['type'] ?? 'buyer');
        $index = (int) ($persona['position'] ?? 0);
        $language = (string) ($context['language'] ?? 'de');
        $topic = FakeCatalog::topic(FakeCatalog::detectTopic(($project['client_name'] ?? '').' '.($project['offer_description'] ?? '')));
        $b2b = in_array($dimensions['market_relationship'] ?? '', ['b2b', 'b2g'], true);
        $recruiting = ($dimensions['campaign_goal'] ?? '') === 'recruiting';

        [$ageMin, $ageMax] = $this->ageRange($type, $index);

        // Each persona gets its own window of interest terms. The first window contains the near
        // miss and the invented term, which the validation step replaces or drops.
        $windows = [[0, 1, 2, 5], [3, 4, 1], [0, 3, 4], [2, 1, 3], [4, 0]];
        $terms = $topic['interest_terms'];
        $interests = [];
        foreach ($windows[$index % count($windows)] as $position) {
            $interests[] = $terms[$position % count($terms)];
        }

        $ideas = array_values((array) ($context['keyword_ideas'] ?? []));
        usort($ideas, static fn (array $a, array $b): int => ((int) ($b['avg_monthly_searches'] ?? 0)) <=> ((int) ($a['avg_monthly_searches'] ?? 0)));
        $keywords = [];
        foreach (array_slice($ideas, ($index * 3) % max(1, count($ideas) - 5), 6) as $i => $idea) {
            $keywords[] = ['text' => (string) $idea['text'], 'match_type' => $i < 2 ? 'EXACT' : ($i < 6 ? 'PHRASE' : 'BROAD')];
        }

        $negatives = $language === 'de'
            ? ['kostenlos', 'gebraucht', 'selber machen', 'ausbildung']
            : ['free', 'used', 'diy', 'training'];
        if (! $recruiting) {
            $negatives[] = $language === 'de' ? 'jobs' : 'jobs';
        }

        $seedSize = match (true) {
            ($dimensions['reach'] ?? '') === 'hyperlocal' => 400,
            $b2b => 250,
            default => 6000,
        };

        $schedule = match (true) {
            $b2b => [['days' => ['MONDAY', 'TUESDAY', 'WEDNESDAY', 'THURSDAY', 'FRIDAY'], 'start_hour' => 7, 'end_hour' => 18]],
            str_contains(mb_strtolower((string) ($project['offer_description'] ?? '')), 'bar') => [['days' => ['THURSDAY', 'FRIDAY', 'SATURDAY'], 'start_hour' => 15, 'end_hour' => 23]],
            default => [],
        };

        return [
            'meta' => [
                'age_min' => $ageMin,
                'age_max' => $ageMax,
                'gender_relevant' => false,
                'genders' => [],
                'gender_rationale' => 'The offer is not gender specific.',
                'interest_terms' => $interests,
                'behavior_terms' => $index % 2 === 0 ? $topic['behavior_terms'] : [],
                'exclusion_terms' => $type === 'negative' ? $topic['exclusion_terms'] : [],
                'placements' => [
                    'mode' => $b2b ? 'manual' : 'advantage_plus',
                    'publisher_platforms' => $b2b ? ['facebook', 'instagram'] : [],
                    'rationale' => $b2b ? 'Keep budget on feed placements where professionals engage.' : 'Let Meta optimise placements across Facebook and Instagram.',
                ],
                'audience_strategy' => [
                    'recommendation' => $b2b ? 'detailed' : (($dimensions['campaign_goal'] ?? '') === 'awareness' ? 'open' : 'advantage_plus_audience'),
                    'rationale' => $b2b
                        ? 'Narrow professional audience; start with validated detailed targeting and refine with lead data.'
                        : 'Broad consumer audience; use the interests as audience suggestions and let Advantage+ expand.',
                ],
                'custom_audience_seeds' => [
                    ['source' => 'website_visitors', 'description' => 'All website visitors (Meta pixel)', 'retention_days' => 180],
                    ['source' => $b2b ? 'lead_form' : 'instagram_engagement', 'description' => $b2b ? 'Leads from lead forms' : 'People who engaged with the Instagram profile', 'retention_days' => 365],
                    ['source' => 'customer_list', 'description' => 'Existing customers (hashed upload, outside felt)', 'retention_days' => 365],
                ],
                'lookalikes' => [
                    ['seed_source' => 'Customer list', 'percentage_tier' => '1%', 'rationale' => 'Closest match to existing customers.', 'estimated_seed_size' => $seedSize],
                    ['seed_source' => 'Website visitors 180 days', 'percentage_tier' => '1-3%', 'rationale' => 'Larger seed, broader reach for prospecting.', 'estimated_seed_size' => $seedSize * 6],
                ],
            ],
            'google' => [
                'keywords' => $keywords,
                'negative_keywords' => array_map(static fn (string $text): array => ['text' => $text, 'match_type' => 'BROAD'], $negatives),
                'custom_segments' => $keywords === [] ? [] : [[
                    'name' => Str::limit((string) ($persona['name'] ?? 'Persona').' – search terms', 110),
                    'type' => 'search_terms',
                    'members' => array_slice(array_map(static fn (array $k): string => $k['text'], $keywords), 0, 10),
                ]],
                'in_market_segments' => $topic['in_market'],
                'affinity_segments' => $topic['affinity'],
                'age_ranges' => $this->googleAgeRanges($ageMin, $ageMax),
                'ad_schedule' => $schedule,
                'rationale' => 'High-intent terms as exact match, core category terms as phrase match.',
            ],
            'linkedin' => ($context['linkedin'] ?? null) === 'requested' ? $this->linkedIn($project, $type, $index) : null,
            'tiktok' => ($context['tiktok'] ?? null) === 'requested' && $type !== 'negative' ? $this->tikTok($project, $index) : null,
        ];
    }

    /**
     * @param  array<string, mixed>  $project
     * @return array<string, mixed>
     */
    private function tikTok(array $project, int $index): array
    {
        $topic = FakeTikTokCatalog::topic(FakeCatalog::detectTopic(($project['client_name'] ?? '').' '.($project['offer_description'] ?? '')));
        $recruiting = (((array) ($project['dimensions'] ?? []))['campaign_goal'] ?? '') === 'recruiting';

        // The first persona gets the near miss (index 3) and the invented term (index 4), which validation
        // replaces or drops; the others get a window of real categories.
        $windows = [[0, 1, 3, 4], [1, 2], [0, 2], [2, 0, 1]];
        $interests = array_map(static fn (int $i): string => $topic['interests'][$i % count($topic['interests'])], $windows[$index % count($windows)]);

        return [
            'interest_terms' => array_values(array_unique($interests)),
            'video_interaction_terms' => array_slice($topic['videos'], $index % 2, 2),
            'creator_interaction_terms' => $index % 2 === 0 ? $topic['creators'] : [],
            'targeting_expansion' => $recruiting
                ? ['enabled' => true, 'rationale' => 'Qualified candidates are a small group; expansion finds similar users who do not show the interests yet.']
                : ['enabled' => false, 'rationale' => 'The validated categories are already broad; expansion would dilute them.'],
            'rationale' => $recruiting
                ? 'Reach potential applicants where they spend time: career and job content, plus the categories of their field.'
                : 'Reach the persona through the content categories it watches and the creators it follows.',
        ];
    }

    /**
     * @param  array<string, mixed>  $project
     * @return array<string, mixed>
     */
    private function linkedIn(array $project, string $type, int $index): array
    {
        $topic = FakeLinkedInCatalog::topic(FakeCatalog::detectTopic(($project['client_name'] ?? '').' '.($project['offer_description'] ?? '')));
        $negative = $type === 'negative';
        $recruiting = (((array) ($project['dimensions'] ?? []))['campaign_goal'] ?? '') === 'recruiting';

        // Each persona gets its own window of titles; the first window holds the near miss (index 3) and the
        // invented title (index 4), which validation replaces or drops.
        $windows = [[0, 1, 3, 4], [1, 2], [0, 2], [2, 1, 0]];
        $titles = array_map(static fn (int $i): string => $topic['job_titles'][$i % count($topic['job_titles'])], $windows[$index % count($windows)]);
        $seniorities = match ($type) {
            'decision_maker' => ['Director', 'CXO', 'Owner'],
            'gatekeeper' => ['Manager', 'Senior'],
            'user', 'influencer' => ['Senior', 'Manager'],
            'applicant' => ['Entry', 'Senior'],
            default => $topic['seniorities'],
        };
        $functions = $topic['job_functions'] === [] ? [] : [$topic['job_functions'][$index % count($topic['job_functions'])]];

        return [
            'job_title_terms' => $negative ? $topic['exclusion_titles'] : array_values(array_unique($titles)),
            'skill_terms' => $negative ? [] : array_slice($topic['skills'], $index % 2, 2),
            // Applicants are reached by what they do, wherever they work now: no industry filter.
            'industry_terms' => $negative || $recruiting ? [] : $topic['industries'],
            'job_function_terms' => $negative ? [] : $functions,
            'seniority_terms' => $negative ? [] : $seniorities,
            'company_size_terms' => $negative ? [] : $topic['company_sizes'],
            'exclusion_title_terms' => $negative ? [] : array_slice($topic['exclusion_titles'], 0, 1),
            'audience_expansion' => $recruiting
                ? ['enabled' => true, 'rationale' => 'The local pool of qualified professionals is small; expansion adds members with similar profiles.']
                : ['enabled' => false, 'rationale' => 'The validated titles already describe the buying group; expansion would add loosely related members.'],
            'rationale' => $recruiting
                ? 'Reach qualified professionals in the region by job title, skills and career stage.'
                : 'Reach the buying group by role and seniority in the target industries.',
        ];
    }

    /**
     * @return array{0: int, 1: int}
     */
    private function ageRange(string $type, int $index): array
    {
        return match ($type) {
            'buyer' => [[25, 44], [28, 54], [30, 60]][$index % 3],
            'decision_maker' => [38, 60],
            'user', 'influencer' => [28, 50],
            'gatekeeper' => [30, 58],
            'applicant' => [[24, 45], [28, 50]][$index % 2],
            'multiplier' => [30, 60],
            'existing_customer' => [30, 60],
            default => [18, 30],
        };
    }

    /**
     * @return list<string>
     */
    private function googleAgeRanges(int $min, int $max): array
    {
        $ranges = [
            'AGE_RANGE_18_24' => [18, 24], 'AGE_RANGE_25_34' => [25, 34], 'AGE_RANGE_35_44' => [35, 44],
            'AGE_RANGE_45_54' => [45, 54], 'AGE_RANGE_55_64' => [55, 64], 'AGE_RANGE_65_UP' => [65, 120],
        ];

        $result = [];
        foreach ($ranges as $key => [$from, $to]) {
            if ($to >= $min && $from <= $max) {
                $result[] = $key;
            }
        }

        return $result;
    }

    /**
     * @param  list<int>  $signalIds
     * @return array<string, mixed>
     */
    private function attribute(string $category, string $label, string $value, string $evidence, array $signalIds, string $rationale): array
    {
        return [
            'category' => $category,
            'label' => $label,
            'value' => $value,
            'evidence_level' => $evidence,
            'signal_ids' => $signalIds,
            'rationale' => $rationale,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function signal(string $kind, string $title, string $content, string $url, float $weight): array
    {
        return ['kind' => $kind, 'title' => $title, 'content' => $content, 'source_url' => $url, 'weight' => $weight];
    }

    /**
     * Pick $count items starting at an offset so different personas get different signals.
     *
     * @param  list<array<string, mixed>>  $items
     * @return list<array<string, mixed>>
     */
    private function pick(array $items, int $offset, int $count): array
    {
        if ($items === []) {
            return [];
        }
        $picked = [];
        for ($i = 0; $i < min($count, count($items)); $i++) {
            $picked[] = $items[($offset + $i) % count($items)];
        }

        return $picked;
    }

    /**
     * @return list<string>
     */
    private function sentences(string $text): array
    {
        $parts = preg_split('/(?<=[.!?])\s+/u', trim($text), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return array_values(array_filter(array_map('trim', $parts), static fn (string $s): bool => mb_strlen($s) > 3));
    }
}
