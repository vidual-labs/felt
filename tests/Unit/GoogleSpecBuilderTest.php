<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Enums\WarningCode;
use App\Models\Persona;
use App\Models\Project;
use App\Support\ArrayReader;
use App\Targeting\Drafts\GoogleDraft;
use App\Targeting\GoogleSpecBuilder;
use App\Targeting\WarningBag;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class GoogleSpecBuilderTest extends TestCase
{
    use RefreshDatabase;

    public function test_sensitive_keywords_and_segments_never_reach_the_google_block(): void
    {
        $project = Project::factory()->make(['language' => 'de']);
        $persona = Persona::factory()->make(['public_id' => 'persona-1']);
        $warnings = new WarningBag;

        $google = $this->app->make(GoogleSpecBuilder::class)->build($project, $persona, GoogleDraft::read(new ArrayReader([
            'keywords' => [
                ['text' => 'natural wine bar', 'match_type' => 'PHRASE'],
                ['text' => 'christian singles', 'match_type' => 'BROAD'],
            ],
            'negative_keywords' => [],
            'custom_segments' => [['name' => 'Search terms', 'type' => 'search_terms', 'members' => ['wine tasting', 'diabetes diet']]],
            'in_market_segments' => ['Diabetes Treatment', 'Food & Dining'],
            'affinity_segments' => ['LGBTQ Community', 'Foodies'],
            'age_ranges' => [],
            'ad_schedule' => [],
            'rationale' => 'test',
        ])), $warnings);

        $this->assertSame(['natural wine bar'], array_column($google['keywords'], 'text'));
        $this->assertSame(['wine tasting'], $google['custom_segments'][0]['members']);
        $this->assertSame(['Food & Dining'], array_column($google['in_market_segments'], 'name'));
        $this->assertSame(['Foodies'], array_column($google['affinity_segments'], 'name'));

        $sensitive = array_filter($warnings->all(), fn (array $w): bool => $w['code'] === WarningCode::SensitiveAttributeExcluded);
        $this->assertCount(4, $sensitive);
    }
}
