<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Enums\EvidenceLevel;
use App\Personas\EvidenceLevelResolver;
use PHPUnit\Framework\TestCase;

final class EvidenceLevelResolverTest extends TestCase
{
    /** @var array<int, true> */
    private array $allowed = [1 => true, 2 => true, 3 => true];

    public function test_sourced_needs_one_real_signal(): void
    {
        $r = (new EvidenceLevelResolver)->resolve(EvidenceLevel::Sourced, [2], $this->allowed);

        $this->assertSame(EvidenceLevel::Sourced, $r['level']);
        $this->assertSame([2], $r['signal_ids']);
        $this->assertFalse($r['downgraded']);
    }

    public function test_invented_signal_ids_are_ignored_and_the_claim_downgraded(): void
    {
        $r = (new EvidenceLevelResolver)->resolve(EvidenceLevel::Sourced, [99, 100], $this->allowed);

        $this->assertSame(EvidenceLevel::Hypothesis, $r['level']);
        $this->assertSame([], $r['signal_ids']);
        $this->assertTrue($r['downgraded']);
    }

    public function test_plausible_needs_two_distinct_signals(): void
    {
        $resolver = new EvidenceLevelResolver;

        $this->assertSame(EvidenceLevel::Plausible, $resolver->resolve(EvidenceLevel::Plausible, [1, 3], $this->allowed)['level']);
        $this->assertSame(EvidenceLevel::Hypothesis, $resolver->resolve(EvidenceLevel::Plausible, [1, 1], $this->allowed)['level']);
    }

    public function test_a_level_is_never_upgraded(): void
    {
        $r = (new EvidenceLevelResolver)->resolve(EvidenceLevel::Hypothesis, [1, 2, 3], $this->allowed);

        $this->assertSame(EvidenceLevel::Hypothesis, $r['level']);
        $this->assertFalse($r['downgraded']);
    }
}
