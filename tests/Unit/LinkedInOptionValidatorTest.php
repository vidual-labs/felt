<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Connectors\Contracts\LinkedInTargeting;
use App\Connectors\Data\LinkedInEntity;
use App\Targeting\LinkedInOptionValidator;
use App\Targeting\SensitiveAttributeGuard;
use App\Targeting\UnvalidatedInterestException;
use PHPUnit\Framework\TestCase;

/**
 * Hard rule, as for Meta: every LinkedIn entity is checked against the Marketing API, replaced by the
 * closest real entity or dropped. Sensitive entities are excluded even when they exist.
 */
final class LinkedInOptionValidatorTest extends TestCase
{
    /** @var list<string> */
    private array $searches = [];

    private function validator(): LinkedInOptionValidator
    {
        $titles = [
            new LinkedInEntity('urn:li:title:1', 'Warehouse Manager', 'titles'),
            new LinkedInEntity('urn:li:title:2', 'Logistics Manager', 'titles'),
            new LinkedInEntity('urn:li:title:3', 'Pastor', 'titles'),
        ];
        $industries = [
            new LinkedInEntity('urn:li:industry:1', 'Machinery Manufacturing', 'industries'),
            new LinkedInEntity('urn:li:industry:2', 'Religious Institutions', 'industries'),
        ];

        $targeting = new class($titles, $industries, $this->searches) implements LinkedInTargeting
        {
            /**
             * @param  list<LinkedInEntity>  $titles
             * @param  list<LinkedInEntity>  $industries
             * @param  list<string>  $searches
             */
            public function __construct(private readonly array $titles, private readonly array $industries, private array &$searches) {}

            public function isFake(): bool
            {
                return true;
            }

            public function search(string $facet, string $query, int $limit = 10): array
            {
                $this->searches[] = $facet.':'.$query;

                // Like the real typeahead: loosely related entities, best first.
                return $this->titles;
            }

            public function entities(string $facet): array
            {
                $this->searches[] = 'list:'.$facet;

                return $facet === 'industries' ? $this->industries : [];
            }

            public function audienceCount(array $criteria): ?int
            {
                return null;
            }
        };

        return new LinkedInOptionValidator($targeting, new SensitiveAttributeGuard);
    }

    public function test_an_exact_title_is_kept_with_its_urn(): void
    {
        $result = $this->validator()->validate(['warehouse manager'], 'titles');

        $this->assertSame([[
            'urn' => 'urn:li:title:1', 'name' => 'Warehouse Manager', 'facet' => 'titles',
            'validated' => true, 'source_term' => 'warehouse manager', 'match' => 'exact',
        ]], $result['items']);
        $this->assertSame([], $result['events']);
    }

    public function test_a_near_miss_is_replaced_and_reported(): void
    {
        $result = $this->validator()->validate(['Warehouse Managers'], 'titles');

        $this->assertSame('urn:li:title:1', $result['items'][0]['urn']);
        $this->assertSame('replaced', $result['items'][0]['match']);
        $this->assertSame('replaced', $result['events'][0]['outcome']);
        $this->assertSame('Warehouse Manager', $result['events'][0]['replacement'] ?? null);
    }

    public function test_an_invented_term_is_dropped(): void
    {
        $result = $this->validator()->validate(['Intralogistik-Verantwortlicher'], 'titles');

        $this->assertSame([], $result['items']);
        $this->assertSame('dropped', $result['events'][0]['outcome']);
    }

    public function test_sensitive_terms_and_sensitive_entities_are_excluded(): void
    {
        $result = $this->validator()->validate(['Religious Institutions', 'Machinery Manufacturing'], 'industries');

        $this->assertSame(['Machinery Manufacturing'], array_column($result['items'], 'name'));
        $this->assertSame('sensitive', $result['events'][0]['outcome']);
        $this->assertSame('religion', $result['events'][0]['category'] ?? null);
    }

    public function test_listed_facets_are_fetched_once_and_duplicates_collapse(): void
    {
        $validator = $this->validator();
        $result = $validator->validate(['Machinery Manufacturing', 'machinery manufacturing', 'Machinery Manufacturer'], 'industries');
        $validator->validate(['Machinery Manufacturing'], 'industries');

        $this->assertCount(1, $result['items']);
        $this->assertSame(['list:industries'], $this->searches);
    }

    public function test_assert_all_validated_rejects_an_entity_without_urn_or_validation(): void
    {
        $item = ['urn' => 'urn:li:title:1', 'name' => 'Warehouse Manager', 'facet' => 'titles', 'validated' => true];
        LinkedInOptionValidator::assertAllValidated(['job_titles' => [$item], 'exclusions' => [$item]]);

        $this->expectException(UnvalidatedInterestException::class);
        LinkedInOptionValidator::assertAllValidated(['job_titles' => [$item], 'exclusions' => [['name' => 'Made up', 'validated' => true]]]);
    }
}
