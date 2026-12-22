<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Targeting\ReachChecker;
use PHPUnit\Framework\TestCase;
use Tests\Support\SpecBlocks;

final class MetaBlockTest extends TestCase
{
    public function test_added_exclusions_leave_out_what_is_targeted_or_already_excluded(): void
    {
        $meta = SpecBlocks::meta([SpecBlocks::metaOption('1', 'Wine')])
            ->with(exclusions: ['interests' => [SpecBlocks::metaOption('2', 'Beer')], 'behaviors' => [], 'custom_audiences' => ['Customers']]);

        $result = $meta->withExcludedInterests([
            SpecBlocks::metaOption('1', 'Wine'),
            SpecBlocks::metaOption('2', 'Beer'),
            SpecBlocks::metaOption('3', 'Fast food'),
            SpecBlocks::metaOption('3', 'Fast food'),
        ]);

        $this->assertSame(['2', '3'], array_column($result->exclusions['interests'], 'id'));
        $this->assertSame(['Customers'], $result->exclusions['custom_audiences']);
        $this->assertSame(['2'], array_column($meta->exclusions['interests'], 'id'));
    }

    public function test_the_api_spec_has_only_the_fields_meta_knows_and_no_empty_parts(): void
    {
        $this->assertSame([
            'geo_locations' => ['countries' => ['DE']],
            'age_min' => 25,
            'age_max' => 44,
            'flexible_spec' => [['interests' => [['id' => '1', 'name' => 'Wine']]]],
        ], ReachChecker::toApiSpec(SpecBlocks::meta([SpecBlocks::metaOption('1', 'Wine')])));
    }
}
