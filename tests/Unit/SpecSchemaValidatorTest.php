<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Targeting\InvalidSpecException;
use App\Targeting\MetaInterestValidator;
use App\Targeting\SpecSchemaValidator;
use App\Targeting\UnvalidatedInterestException;
use Database\Factories\TargetingSpecFactory;
use Tests\TestCase;

final class SpecSchemaValidatorTest extends TestCase
{
    private function validator(): SpecSchemaValidator
    {
        return app(SpecSchemaValidator::class);
    }

    public function test_a_complete_spec_is_valid(): void
    {
        $this->assertSame([], $this->validator()->errors(TargetingSpecFactory::minimalSpec()));
        $this->validator()->assertValid(TargetingSpecFactory::minimalSpec());
    }

    public function test_missing_required_fields_are_reported(): void
    {
        $spec = TargetingSpecFactory::minimalSpec();
        unset($spec['provenance']);

        $this->assertNotSame([], $this->validator()->errors($spec));
        $this->expectException(InvalidSpecException::class);
        $this->validator()->assertValid($spec);
    }

    public function test_an_unknown_schema_version_is_rejected(): void
    {
        $spec = TargetingSpecFactory::minimalSpec();
        $spec['schema_version'] = '9.9.9';

        $this->assertNotSame([], $this->validator()->errors($spec));
    }

    public function test_each_version_is_validated_against_its_own_schema(): void
    {
        // A v1 spec stays valid; relabelled as v2 it lacks the LinkedIn block v2 requires.
        $v1 = TargetingSpecFactory::minimalSpec();
        $this->assertSame([], $this->validator()->errors($v1));

        $v2 = $v1;
        $v2['schema_version'] = '2.0.0';
        $this->assertNotSame([], $this->validator()->errors($v2));

        $v2['personas'][0]['linkedin'] = null;
        $this->assertSame([], $this->validator()->errors($v2));
    }

    public function test_a_v3_spec_needs_the_custom_audiences_block(): void
    {
        $spec = TargetingSpecFactory::minimalSpec();
        $spec['schema_version'] = '3.0.0';
        $spec['personas'][0]['linkedin'] = null;
        $this->assertNotSame([], $this->validator()->errors($spec));

        $spec['custom_audiences'] = null;
        $this->assertSame([], $this->validator()->errors($spec));

        $spec['custom_audiences'] = [
            'source' => 'imported customer data',
            'classification' => 'client_confidential',
            'identifiers' => ['email', 'first_name', 'last_name', 'postal_code', 'country'],
            'hashing' => 'sha256',
            'lists' => [[
                'id' => 'all-customers', 'name' => 'All customers', 'segment' => null, 'persona_id' => null, 'customers' => 150,
                'uses' => [['use' => 'exclusion', 'persona_ids' => ['p1']]],
                'files' => [['platform' => 'meta', 'file' => 'meta/all-customers.csv', 'min_size' => 100, 'below_minimum' => false, 'notes' => []]],
            ]],
        ];
        $this->assertSame([], $this->validator()->errors($spec));

        $spec['custom_audiences']['lists'][0]['uses'][0]['use'] = 'retargeting';
        $this->assertNotSame([], $this->validator()->errors($spec));
    }

    public function test_a_v4_spec_needs_the_tiktok_key_and_refuses_tiktok_as_lead_platform(): void
    {
        $option = static fn (string $id, string $name, string $type): array => ['id' => $id, 'name' => $name, 'type' => $type, 'validated' => true, 'source_term' => $name, 'match' => 'exact'];
        $spec = TargetingSpecFactory::minimalSpec();
        $spec['schema_version'] = '4.0.0';
        $spec['personas'][0]['linkedin'] = null;
        $spec['custom_audiences'] = null;
        $this->assertNotSame([], $this->validator()->errors($spec));

        $spec['personas'][0]['tiktok'] = null;
        $this->assertSame([], $this->validator()->errors($spec));

        $spec['personas'][0]['tiktok'] = [
            'locations' => [$option('990601', 'Germany', 'country')], 'unresolved_locations' => [], 'languages' => [$option('de', 'German', 'language')],
            'age_groups' => ['AGE_18_24', 'AGE_25_34'], 'gender' => 'GENDER_UNLIMITED', 'interests' => [$option('990404', 'Wine', 'interest')],
            'video_interactions' => ['categories' => [], 'user_actions' => ['WATCHED_TO_END', 'LIKED'], 'period_days' => 15],
            'creator_interactions' => ['categories' => [$option('9905012', 'Food & Drink', 'creator_interaction')], 'user_actions' => ['FOLLOWING'], 'period_days' => 15],
            'excluded_custom_audiences' => [], 'targeting_expansion' => ['enabled' => false, 'rationale' => ''], 'rationale' => '',
            'audience_size' => ['lower' => 80_000, 'upper' => 100_000, 'status' => 'ok'], 'restrictions_applied' => [],
        ];
        $this->assertSame([], $this->validator()->errors($spec));
        $this->validator()->assertValid($spec);

        // TikTok is never the lead platform, and its age groups are TikTok's own.
        $lead = $spec;
        $lead['personas'][0]['primary_platform'] = 'tiktok';
        $this->assertNotSame([], $this->validator()->errors($lead));
        $ages = $spec;
        $ages['personas'][0]['tiktok']['age_groups'] = ['AGE_13_17'];
        $this->assertNotSame([], $this->validator()->errors($ages));

        $spec['personas'][0]['tiktok']['creator_interactions']['categories'][0]['validated'] = false;
        $this->expectException(InvalidSpecException::class);
        $this->validator()->assertValid($spec);
    }

    public function test_a_v2_spec_with_an_unvalidated_linkedin_entity_is_refused(): void
    {
        $entity = ['urn' => 'urn:li:title:1', 'name' => 'Warehouse Manager', 'facet' => 'titles', 'validated' => true, 'source_term' => 'Warehouse Manager', 'match' => 'exact'];
        $spec = TargetingSpecFactory::minimalSpec();
        $spec['schema_version'] = '2.0.0';
        $spec['personas'][0]['primary_platform'] = 'linkedin';
        $spec['personas'][0]['linkedin'] = [
            'locations' => [['urn' => 'urn:li:geo:1', 'name' => 'Germany', 'facet' => 'locations', 'validated' => true, 'source_term' => 'Germany', 'match' => 'exact']],
            'unresolved_locations' => [], 'interface_locales' => [], 'job_titles' => [$entity], 'skills' => [], 'job_functions' => [],
            'seniorities' => [], 'industries' => [], 'company_sizes' => [], 'exclusions' => [],
            'audience_expansion' => ['enabled' => false, 'rationale' => ''], 'rationale' => '',
            'audience_count' => ['total' => 48_000, 'status' => 'ok'], 'restrictions_applied' => [],
        ];
        $this->assertSame([], $this->validator()->errors($spec));
        $this->validator()->assertValid($spec);

        $spec['personas'][0]['linkedin']['job_titles'][0]['urn'] = 'title-1';
        $this->assertNotSame([], $this->validator()->errors($spec));

        $spec['personas'][0]['linkedin']['job_titles'][0] = ['urn' => 'urn:li:title:1', 'name' => 'Warehouse Manager', 'facet' => 'titles', 'validated' => false, 'source_term' => 'x', 'match' => 'exact'];
        $this->expectException(InvalidSpecException::class);
        $this->validator()->assertValid($spec);
    }

    public function test_an_unvalidated_interest_makes_the_spec_invalid(): void
    {
        $spec = TargetingSpecFactory::minimalSpec();
        $spec['personas'][0]['meta']['interests'][0]['validated'] = false;

        $this->assertNotSame([], $this->validator()->errors($spec));
    }

    public function test_an_interest_without_id_is_rejected(): void
    {
        $spec = TargetingSpecFactory::minimalSpec();
        unset($spec['personas'][0]['meta']['interests'][0]['id']);

        $this->expectException(InvalidSpecException::class);
        $this->validator()->assertValid($spec);
    }

    public function test_assert_all_validated_guards_meta_blocks_independently_of_the_schema(): void
    {
        $meta = TargetingSpecFactory::minimalSpec()['personas'][0]['meta'];
        MetaInterestValidator::assertAllValidated($meta);

        $meta['exclusions']['interests'][] = ['name' => 'Made up interest'];

        $this->expectException(UnvalidatedInterestException::class);
        MetaInterestValidator::assertAllValidated($meta);
    }

    public function test_a_negative_persona_cannot_carry_platform_blocks(): void
    {
        $spec = TargetingSpecFactory::minimalSpec();
        $spec['personas'][0]['type'] = 'negative';
        $spec['personas'][0]['is_negative'] = true;

        $this->assertNotSame([], $this->validator()->errors($spec));
    }
}
