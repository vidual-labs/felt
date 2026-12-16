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

    public function test_missing_sections_compare_without_errors(): void
    {
        $diff = (new SpecDiffer)->diff([], TargetingSpecFactory::minimalSpec());

        $this->assertSame(1, $diff['summary']['personas_added']);
        $this->assertTrue($diff['summary']['has_changes']);
    }
}
