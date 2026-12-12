<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Connectors\Contracts\MetaTargeting;
use App\Connectors\Data\ReachEstimate;
use App\Connectors\Data\TargetingOption;
use App\Targeting\MetaInterestValidator;
use App\Targeting\SensitiveAttributeGuard;
use PHPUnit\Framework\TestCase;

/**
 * Hard rule: every Meta interest is checked via targeting search, replaced by the closest real
 * option or dropped. Sensitive options are excluded even when they exist.
 */
final class MetaInterestValidatorTest extends TestCase
{
    private function validator(): MetaInterestValidator
    {
        $catalog = [
            new TargetingOption('1', 'Wine', 'interests', ['Interests', 'Food and drink'], 100_000, 120_000),
            new TargetingOption('2', 'Natural wine', 'interests', ['Interests', 'Food and drink'], 20_000, 25_000),
            new TargetingOption('3', 'Restaurants', 'interests', ['Interests', 'Food and drink'], 500_000, 600_000),
            new TargetingOption('4', "Alzheimer's disease", 'interests', ['Interests', 'Health'], 10_000, 12_000),
            new TargetingOption('5', 'Frequent travelers', 'behaviors', ['Behaviors', 'Travel'], 50_000, 60_000),
        ];

        $targeting = new class($catalog) implements MetaTargeting
        {
            /** @param list<TargetingOption> $catalog */
            public function __construct(private readonly array $catalog) {}

            public function isFake(): bool
            {
                return true;
            }

            public function search(string $query, string $type, int $limit = 10): array
            {
                // Like the real API: returns loosely related options, best first.
                return array_values(array_filter($this->catalog, static fn (TargetingOption $o): bool => $o->type === $type));
            }

            public function locales(string $languageName): array
            {
                return [];
            }

            public function reachEstimate(array $targetingSpec): ?ReachEstimate
            {
                return null;
            }
        };

        return new MetaInterestValidator($targeting, new SensitiveAttributeGuard);
    }

    public function test_an_exact_match_is_kept_with_its_real_id(): void
    {
        $result = $this->validator()->validate(['wine'], 'interests');

        $this->assertCount(1, $result['items']);
        $this->assertSame('1', $result['items'][0]['id']);
        $this->assertSame('exact', $result['items'][0]['match']);
        $this->assertTrue($result['items'][0]['validated']);
        $this->assertSame([], $result['events']);
    }

    public function test_a_near_miss_is_replaced_by_the_closest_real_option(): void
    {
        $result = $this->validator()->validate(['Natural wines'], 'interests');

        $this->assertSame('Natural wine', $result['items'][0]['name']);
        $this->assertSame('replaced', $result['items'][0]['match']);
        $this->assertSame('Natural wines', $result['items'][0]['source_term']);
        $this->assertSame('replaced', $result['events'][0]['outcome']);
    }

    public function test_an_invented_interest_is_dropped(): void
    {
        $result = $this->validator()->validate(['Underground supper club scene'], 'interests');

        $this->assertSame([], $result['items']);
        $this->assertSame('dropped', $result['events'][0]['outcome']);
    }

    public function test_lexically_similar_but_unrelated_options_are_not_swapped(): void
    {
        $result = $this->validator()->validate(['Students'], 'interests');

        $this->assertSame([], $result['items'], '"Students" must not become "Restaurants".');
        $this->assertSame('dropped', $result['events'][0]['outcome']);
    }

    public function test_sensitive_terms_are_excluded_even_if_the_option_exists(): void
    {
        $result = $this->validator()->validate(["Alzheimer's disease", 'Dementia care'], 'interests');

        $this->assertSame([], $result['items']);
        $this->assertSame(['sensitive', 'sensitive'], array_column($result['events'], 'outcome'));
        $this->assertSame('health', $result['events'][0]['category'] ?? null);
    }

    public function test_duplicates_collapse_to_one_option(): void
    {
        $result = $this->validator()->validate(['Wine', 'wine', 'WINE '], 'interests');

        $this->assertCount(1, $result['items']);
    }

    public function test_behaviors_are_searched_separately(): void
    {
        $result = $this->validator()->validate(['Frequent travelers', 'Wine'], 'behaviors');

        $this->assertSame(['5'], array_column($result['items'], 'id'));
    }

    public function test_similarity_scoring(): void
    {
        $this->assertSame(100.0, MetaInterestValidator::similarity('Wine', 'wine'));
        $this->assertGreaterThanOrEqual(80.0, MetaInterestValidator::similarity('wine', 'natural wine'));
        $this->assertGreaterThanOrEqual(75.0, MetaInterestValidator::similarity('craft beer bars', 'craft beer'));
        $this->assertLessThan(MetaInterestValidator::MIN_SIMILARITY, MetaInterestValidator::similarity('students', 'restaurants'));
        $this->assertLessThan(MetaInterestValidator::MIN_SIMILARITY, MetaInterestValidator::similarity('tee', 'Teenagers'), 'a fragment of a word is not a match');
        $this->assertLessThan(MetaInterestValidator::MIN_SIMILARITY, MetaInterestValidator::similarity('art', 'Martial arts'));
    }
}
