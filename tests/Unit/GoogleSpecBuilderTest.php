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

        $this->assertSame(['natural wine bar'], array_column($google->keywords, 'text'));
        $this->assertSame(['wine tasting'], $google->customSegments[0]['members']);
        $this->assertSame(['Food & Dining'], array_column($google->inMarketSegments, 'name'));
        $this->assertSame(['Foodies'], array_column($google->affinitySegments, 'name'));

        $sensitive = array_filter($warnings->all(), fn (array $w): bool => $w['code'] === WarningCode::SensitiveAttributeExcluded);
        $this->assertCount(4, $sensitive);
    }

    public function test_added_negative_keywords_never_block_an_own_keyword(): void
    {
        $google = $this->app->make(GoogleSpecBuilder::class)->build(Project::factory()->make(), Persona::factory()->make(), GoogleDraft::read(new ArrayReader([
            'keywords' => [['text' => 'natural wine bar', 'match_type' => 'PHRASE']],
            'negative_keywords' => [['text' => 'Jobs', 'match_type' => 'BROAD']],
            'custom_segments' => [],
            'in_market_segments' => [],
            'affinity_segments' => [],
            'age_ranges' => [],
            'ad_schedule' => [],
            'rationale' => 'test',
        ])), new WarningBag);

        $merged = $google->withNegativeKeywords([
            ['text' => 'wine bar', 'match_type' => 'BROAD'],
            ['text' => 'win', 'match_type' => 'BROAD'],
            ['text' => 'jobs', 'match_type' => 'EXACT'],
        ]);

        // "wine bar" is part of the own keyword, "win" only of a word in it; a repeated term is kept once.
        $this->assertSame([
            ['text' => 'jobs', 'match_type' => 'EXACT'],
            ['text' => 'win', 'match_type' => 'BROAD'],
        ], $merged->negativeKeywords);
        $this->assertSame(['jobs'], array_column($google->negativeKeywords, 'text'));
        $this->assertSame($merged->negativeKeywords, $merged->toArray()['negative_keywords']);
    }
}
