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

    public function test_the_schema_version_is_pinned(): void
    {
        $spec = TargetingSpecFactory::minimalSpec();
        $spec['schema_version'] = '2.0.0';

        $this->assertNotSame([], $this->validator()->errors($spec));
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
