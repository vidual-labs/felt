<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\SpecFormat;
use App\Targeting\SpecDiffer;
use Database\Factories\TargetingSpecFactory;
use PHPUnit\Framework\TestCase;

final class SpecDifferTest extends TestCase
{
    /**
     * @return array<string, mixed>
     */
    private static function option(string $id, string $name): array
    {
        return ['id' => $id, 'name' => $name, 'validated' => true, 'source_term' => $name, 'match' => 'exact', 'path' => [], 'audience_size_lower_bound' => null, 'audience_size_upper_bound' => null];
    }

    /**
     * @param  list<array<string, mixed>>  $changes
     * @return array<string, mixed>|null
     */
    private static function change(array $changes, string $section, string $field): ?array
    {
        foreach ($changes as $change) {
            if ($change['section'] === $section && $change['field'] === $field) {
                return $change;
            }
        }

        return null;
    }

    public function test_identical_specs_have_no_changes(): void
    {
        $spec = TargetingSpecFactory::minimalSpec();

        $diff = (new SpecDiffer)->diff($spec, $spec);

        $this->assertFalse($diff['summary']['has_changes']);
        $this->assertSame(0, $diff['summary']['changes']);
        $this->assertSame(1, $diff['summary']['personas_unchanged']);
        $this->assertSame('unchanged', $diff['personas'][0]['status']);
        $this->assertSame('id', $diff['personas'][0]['matched_by']);
    }

    public function test_meta_option_age_and_reach_changes_are_reported(): void
    {
        $from = TargetingSpecFactory::minimalSpec();
        $to = $from;
        $to['personas'][0]['meta']['interests'] = [self::option('990100000002', 'Cooking')];
        $to['personas'][0]['meta']['age_min'] = 30;
        $to['personas'][0]['meta']['reach_estimate'] = ['lower' => 100_000, 'upper' => 200_000, 'status' => 'ok'];

        $diff = (new SpecDiffer)->diff($from, $to);
        $changes = $diff['personas'][0]['changes'];

        $this->assertSame('changed', $diff['personas'][0]['status']);
        $interests = self::change($changes, 'meta', 'interests');
        $this->assertNotNull($interests);
        $this->assertSame([['key' => '990100000002', 'label' => 'Cooking']], $interests['added']);
        $this->assertSame([['key' => '990100000001', 'label' => 'Wine']], $interests['removed']);
        $age = self::change($changes, 'meta', 'age');
        $this->assertSame(['min' => 25, 'max' => 44], $age['from'] ?? null);
        $this->assertSame('30–44', SpecFormat::diffValue('age', $age['to'] ?? null));
        $reach = self::change($changes, 'meta', 'reach_estimate');
        $this->assertSame('Reach OK · 100k – 200k people', SpecFormat::diffValue('reach_estimate', $reach['to'] ?? null));
        $this->assertSame(3, $diff['summary']['changes']);
    }

    public function test_regenerated_personas_are_matched_by_name_and_their_warnings_follow(): void
    {
        $from = TargetingSpecFactory::minimalSpec();
        $from['warnings'] = [['code' => 'reach_too_small', 'severity' => 'warning', 'platform' => 'meta', 'persona_id' => 'p1', 'message' => 'Audience too small.']];
        $to = $from;
        $to['personas'][0]['id'] = 'p9';
        $to['warnings'][0]['persona_id'] = 'p9';

        $diff = (new SpecDiffer)->diff($from, $to);

        $this->assertSame('unchanged', $diff['personas'][0]['status']);
        $this->assertSame('name', $diff['personas'][0]['matched_by']);
        $this->assertSame('p1', $diff['personas'][0]['previous_id']);
        $this->assertSame('p9', $diff['personas'][0]['id']);
        $this->assertSame([], $diff['warnings']['added']);
        $this->assertSame([], $diff['warnings']['resolved']);
        $this->assertFalse($diff['summary']['has_changes']);
    }

    public function test_added_and_removed_personas_and_warnings(): void
    {
        $from = TargetingSpecFactory::minimalSpec();
        $to = $from;
        $to['personas'][0]['id'] = 'p2';
        $to['personas'][0]['name'] = 'Gift buyer';
        $to['warnings'] = [['code' => 'persona_overlap', 'severity' => 'info', 'platform' => null, 'persona_id' => 'p2', 'message' => 'Overlap.']];

        $diff = (new SpecDiffer)->diff($from, $to);

        $this->assertSame(['added', 'removed'], array_column($diff['personas'], 'status'));
        $this->assertSame('Gift buyer', $diff['personas'][0]['name']);
        $this->assertSame('Buyer', $diff['personas'][1]['name']);
        $this->assertSame(1, $diff['summary']['warnings_added']);
        $this->assertTrue($diff['summary']['has_changes']);
    }

    public function test_project_dimensions_and_special_ad_categories(): void
    {
        $from = TargetingSpecFactory::minimalSpec();
        $to = $from;
        $to['project']['dimensions']['campaign_goal'] = 'recruiting';
        $to['special_ad_categories'] = ['employment'];

        $diff = (new SpecDiffer)->diff($from, $to);

        $goal = self::change($diff['project_changes'], 'project', 'campaign_goal');
        $this->assertSame(['sales', 'recruiting'], [$goal['from'] ?? null, $goal['to'] ?? null]);
        $categories = self::change($diff['project_changes'], 'project', 'special_ad_categories');
        $this->assertSame([['key' => 'employment', 'label' => 'employment']], $categories['added'] ?? null);
    }

    public function test_customer_lists_are_compared_by_id_and_size(): void
    {
        $from = TargetingSpecFactory::minimalSpec(); // schema 1.0.0: no custom_audiences at all
        $to = $from;
        $to['custom_audiences'] = ['lists' => [
            ['id' => 'all-customers', 'name' => 'All customers', 'customers' => 1200],
            ['id' => 'segment-a', 'name' => 'Segment A', 'customers' => 700],
        ]];
        $later = $to;
        $later['custom_audiences']['lists'][1]['customers'] = 650;

        $added = self::change((new SpecDiffer)->diff($from, $to)['project_changes'], 'project', 'customer_lists');
        $this->assertSame(['All customers (1,200 customers)', 'Segment A (700 customers)'], array_column($added['added'] ?? [], 'label'));

        $resized = self::change((new SpecDiffer)->diff($to, $later)['project_changes'], 'project', 'customer_lists');
        $this->assertSame(['Segment A (650 customers)'], array_column($resized['added'] ?? [], 'label'));
        $this->assertSame(['Segment A (700 customers)'], array_column($resized['removed'] ?? [], 'label'));
    }

    public function test_a_platform_section_that_appears_is_one_change(): void
    {
        $from = TargetingSpecFactory::minimalSpec();
        $to = $from;
        $to['personas'][0]['meta'] = null;
        $to['personas'][0]['google'] = [
            'keywords' => [['text' => 'wein kaufen', 'match_type' => 'PHRASE', 'avg_monthly_searches' => 900, 'competition' => null, 'cpc_low' => null, 'cpc_high' => null, 'currency' => null]],
        ];

        $changes = (new SpecDiffer)->diff($from, $to)['personas'][0]['changes'];

        $meta = self::change($changes, 'meta', 'included');
        $this->assertSame([true, false], [$meta['from'] ?? null, $meta['to'] ?? null]);
        $google = self::change($changes, 'google', 'included');
        $this->assertSame([false, true], [$google['from'] ?? null, $google['to'] ?? null]);
        $this->assertSame('Not included', SpecFormat::diffValue('included', false));
        $this->assertCount(2, $changes);
    }

    public function test_google_keywords_and_negative_persona_contributions(): void
    {
        $google = static fn (array $keywords): array => [
            'keywords' => $keywords, 'negative_keywords' => [], 'custom_segments' => [], 'in_market_segments' => [], 'affinity_segments' => [],
            'demographics' => ['age_ranges' => [], 'genders' => []], 'locations' => [], 'languages' => [],
            'volume_summary' => ['total_monthly_searches' => 1_000, 'status' => 'ok', 'currency' => 'EUR'],
        ];
        $keyword = static fn (string $text, string $match): array => ['text' => $text, 'match_type' => $match, 'avg_monthly_searches' => null, 'competition' => null, 'cpc_low' => null, 'cpc_high' => null, 'currency' => null];
        $negative = static fn (array $keywords): array => [
            'id' => 'n1', 'type' => 'negative', 'name' => 'Bargain hunter', 'headline' => '', 'summary' => '', 'is_negative' => true,
            'primary_platform' => null, 'classification' => 'public', 'evidence' => ['sourced' => 0, 'plausible' => 0, 'hypothesis' => 1],
            'meta' => null, 'google' => null,
            'exclusion_contributions' => ['meta_interests' => [], 'meta_behaviors' => [], 'google_negative_keywords' => $keywords],
        ];

        $from = TargetingSpecFactory::minimalSpec();
        $from['personas'][0]['google'] = $google([$keyword('wein', 'EXACT')]);
        $from['personas'][] = $negative([]);
        $to = TargetingSpecFactory::minimalSpec();
        $to['personas'][0]['google'] = $google([$keyword('wein', 'EXACT'), $keyword('rotwein', 'PHRASE')]);
        $to['personas'][] = $negative([['text' => 'gratis', 'match_type' => 'BROAD']]);

        $diff = (new SpecDiffer)->diff($from, $to);

        $keywords = self::change($diff['personas'][0]['changes'], 'google', 'keywords');
        $this->assertSame([['key' => 'rotwein|PHRASE', 'label' => '"rotwein"']], $keywords['added'] ?? null);
        $this->assertSame([], $keywords['removed'] ?? null);
        $contributed = self::change($diff['personas'][1]['changes'], 'exclusions', 'google_negative_keywords');
        $this->assertSame('gratis', $contributed['added'][0]['label'] ?? null);
        $this->assertTrue($diff['personas'][1]['is_negative']);
    }

    public function test_linkedin_blocks_and_contributions_are_compared(): void
    {
        $entity = static fn (string $urn, string $name, string $facet): array => ['urn' => $urn, 'name' => $name, 'facet' => $facet, 'validated' => true, 'source_term' => $name, 'match' => 'exact'];
        $linkedin = static fn (array $titles, ?int $total, bool $expansion): array => [
            'locations' => [$entity('urn:li:geo:1', 'Germany', 'locations')], 'unresolved_locations' => [], 'interface_locales' => [],
            'job_titles' => $titles, 'skills' => [], 'job_functions' => [], 'seniorities' => [], 'industries' => [], 'company_sizes' => [],
            'exclusions' => [], 'audience_expansion' => ['enabled' => $expansion, 'rationale' => ''], 'rationale' => '',
            'audience_count' => ['total' => $total, 'status' => $total === null ? 'unavailable' : 'ok'], 'restrictions_applied' => [],
        ];

        // A v1 spec has no LinkedIn key at all: the block appearing is one change.
        $v1 = TargetingSpecFactory::minimalSpec();
        $v2 = $v1;
        $v2['schema_version'] = '2.0.0';
        $v2['personas'][0]['linkedin'] = $linkedin([$entity('urn:li:title:1', 'Warehouse Manager', 'titles')], null, false);

        $changes = (new SpecDiffer)->diff($v1, $v2)['personas'][0]['changes'];
        $included = self::change($changes, 'linkedin', 'included');
        $this->assertSame([false, true], [$included['from'] ?? null, $included['to'] ?? null]);
        $this->assertCount(1, $changes);

        $v3 = $v2;
        $v3['personas'][0]['linkedin'] = $linkedin([$entity('urn:li:title:1', 'Warehouse Manager', 'titles'), $entity('urn:li:title:2', 'Plant Manager', 'titles')], 48_000, true);
        $v3['personas'][] = [
            'id' => 'n1', 'type' => 'negative', 'name' => 'Student', 'headline' => '', 'summary' => '', 'is_negative' => true,
            'primary_platform' => null, 'classification' => 'public', 'evidence' => ['sourced' => 0, 'plausible' => 0, 'hypothesis' => 1],
            'meta' => null, 'google' => null, 'linkedin' => null,
            'exclusion_contributions' => ['meta_interests' => [], 'meta_behaviors' => [], 'google_negative_keywords' => [], 'linkedin' => [$entity('urn:li:title:9', 'Intern', 'titles')]],
        ];

        $diff = (new SpecDiffer)->diff($v2, $v3);
        $changes = $diff['personas'][0]['changes'];

        $titles = self::change($changes, 'linkedin', 'job_titles');
        $this->assertSame([['key' => 'urn:li:title:2', 'label' => 'Plant Manager']], $titles['added'] ?? null);
        $count = self::change($changes, 'linkedin', 'audience_count');
        $this->assertSame(['total' => 48_000, 'status' => 'ok'], $count['to'] ?? null);
        $this->assertSame('Audience OK · 48k members', SpecFormat::diffValue('audience_count', $count['to'] ?? null));
        $expansion = self::change($changes, 'linkedin', 'audience_expansion');
        $this->assertSame('On', SpecFormat::diffValue('audience_expansion', $expansion['to'] ?? null));
        $this->assertSame('added', $diff['personas'][1]['status']);
    }

    public function test_tiktok_blocks_are_compared(): void
    {
        $option = static fn (string $id, string $name, string $type): array => ['id' => $id, 'name' => $name, 'type' => $type, 'validated' => true, 'source_term' => $name, 'match' => 'exact'];
        $tiktok = static fn (array $interests, array $ages, string $gender, ?int $upper): array => [
            'locations' => [$option('990623', 'München', 'city')], 'unresolved_locations' => [], 'languages' => [$option('de', 'German', 'language')],
            'age_groups' => $ages, 'gender' => $gender, 'interests' => $interests,
            'video_interactions' => ['categories' => [$option('9905011', 'Food & Drink', 'video_interaction')], 'user_actions' => ['WATCHED_TO_END'], 'period_days' => 15],
            'creator_interactions' => ['categories' => [], 'user_actions' => ['FOLLOWING'], 'period_days' => 15],
            'excluded_custom_audiences' => [], 'targeting_expansion' => ['enabled' => false, 'rationale' => ''], 'rationale' => '',
            'audience_size' => ['lower' => $upper === null ? null : (int) ($upper * 0.8), 'upper' => $upper, 'status' => $upper === null ? 'unavailable' : 'ok'],
            'restrictions_applied' => [],
        ];

        // A v3 spec has no TikTok key at all: the block appearing is one change.
        $v3 = TargetingSpecFactory::minimalSpec();
        $v4 = $v3;
        $v4['schema_version'] = '4.0.0';
        $v4['personas'][0]['tiktok'] = $tiktok([$option('990404', 'Wine', 'interest')], ['AGE_25_34'], 'GENDER_UNLIMITED', null);

        $changes = (new SpecDiffer)->diff($v3, $v4)['personas'][0]['changes'];
        $included = self::change($changes, 'tiktok', 'included');
        $this->assertSame([false, true], [$included['from'] ?? null, $included['to'] ?? null]);
        $this->assertCount(1, $changes);

        $next = $v4;
        $next['personas'][0]['tiktok'] = $tiktok([$option('990404', 'Wine', 'interest'), $option('990406', 'Nightlife', 'interest')], ['AGE_25_34', 'AGE_55_100'], 'GENDER_FEMALE', 50_000);

        $changes = (new SpecDiffer)->diff($v4, $next)['personas'][0]['changes'];
        $this->assertSame([['key' => '990406', 'label' => 'Nightlife']], self::change($changes, 'tiktok', 'interests')['added'] ?? null);
        $this->assertSame([['key' => 'AGE_55_100', 'label' => '55+']], self::change($changes, 'tiktok', 'age_groups')['added'] ?? null);
        $gender = self::change($changes, 'tiktok', 'gender');
        $this->assertSame('Women', SpecFormat::diffValue('gender', $gender['to'] ?? null));
        $size = self::change($changes, 'tiktok', 'audience_size');
        $this->assertSame('Reach OK · 40k – 50k people', SpecFormat::diffValue('audience_size', $size['to'] ?? null));
        $this->assertNull(self::change($changes, 'tiktok', 'video_interactions'));
    }

    public function test_missing_sections_compare_without_errors(): void
    {
        $diff = (new SpecDiffer)->diff([], TargetingSpecFactory::minimalSpec());

        $this->assertSame(1, $diff['summary']['personas_added']);
        $this->assertTrue($diff['summary']['has_changes']);
    }
}
