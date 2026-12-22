<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Enums\EvidenceLevel;
use App\Enums\PersonaType;
use App\Personas\Drafts\PersonaDraft;
use App\Personas\Drafts\RefinementDraft;
use PHPUnit\Framework\TestCase;
use UnexpectedValueException;

final class PersonaDraftsTest extends TestCase
{
    private const ATTRIBUTE = ['category' => 'goals', 'label' => 'Goal', 'value' => 'Saves time', 'rationale' => 'Said so.'];

    private const PERSONA = ['type' => 'buyer', 'name' => 'Anna', 'headline' => 'Busy parent', 'summary' => 'Plans ahead.'];

    public function test_generated_personas_are_read_with_their_evidence_claims(): void
    {
        $personas = PersonaDraft::listFromArray(['personas' => [
            self::PERSONA + ['attributes' => [self::ATTRIBUTE + ['evidence_level' => 'plausible', 'signal_ids' => [4, 7.0]]]],
            ['type' => 'negative'] + self::PERSONA + ['attributes' => []],
        ]]);

        $this->assertSame([PersonaType::Buyer, PersonaType::Negative], [$personas[0]->type ?? null, $personas[1]->type ?? null]);
        $attribute = $personas[0]->attributes[0] ?? null;
        $this->assertSame(EvidenceLevel::Plausible, $attribute?->evidenceLevel);
        $this->assertSame([4, 7], $attribute->signalIds);
    }

    public function test_a_refinement_may_leave_out_the_segment_parts(): void
    {
        $draft = RefinementDraft::fromArray(['attributes' => [self::ATTRIBUTE + ['persona_index' => 1, 'source' => 'briefing']]]);

        $this->assertSame(1, $draft->attributes[0]['persona'] ?? null);
        $this->assertSame('briefing', $draft->attributes[0]['attribute']->source);
        $this->assertSame([], $draft->segmentMatches);
        $this->assertSame([], $draft->newPersonas);
    }

    public function test_segments_can_match_a_persona_none_or_become_a_new_one(): void
    {
        $draft = RefinementDraft::fromArray([
            'attributes' => [],
            'segment_matches' => [
                ['segment_index' => 0, 'persona_index' => 2, 'rationale' => ''],
                ['segment_index' => 1, 'persona_index' => null, 'rationale' => ''],
            ],
            'new_personas' => [self::PERSONA + ['segment_index' => 1, 'attributes' => [self::ATTRIBUTE + ['source' => 'customer_data']]]],
        ]);

        $this->assertSame([['segment' => 0, 'persona' => 2], ['segment' => 1, 'persona' => null]], $draft->segmentMatches);
        $this->assertSame(1, $draft->newPersonas[0]->segmentIndex ?? null);
        $this->assertSame('customer_data', $draft->newPersonas[0]->attributes[0]->source);
    }

    public function test_errors_do_not_repeat_confidential_values(): void
    {
        try {
            RefinementDraft::fromArray(['attributes' => [['value' => ['Secret client fact']] + self::ATTRIBUTE + ['persona_index' => 0, 'source' => 'briefing']]]);
            $this->fail('No exception was thrown.');
        } catch (UnexpectedValueException $e) {
            $this->assertStringContainsString('attributes.0.value', $e->getMessage());
            $this->assertStringNotContainsString('Secret', $e->getMessage());
        }
    }
}
