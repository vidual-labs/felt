<?php

declare(strict_types=1);

namespace App\Enums;

enum EvidenceLevel: string
{
    use HasOptions;

    case Sourced = 'sourced';
    case Plausible = 'plausible';
    case Hypothesis = 'hypothesis';

    public function label(): string
    {
        return match ($this) {
            self::Sourced => 'Sourced',
            self::Plausible => 'Plausible',
            self::Hypothesis => 'Hypothesis',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Sourced => 'Stated directly in at least one linked source.',
            self::Plausible => 'Inferred from two or more linked signals.',
            self::Hypothesis => 'Model assumption without evidence. Verify with the client.',
        };
    }

    /**
     * Minimum number of linked signals required for this level.
     */
    public function minimumSignals(): int
    {
        return match ($this) {
            self::Sourced => 1,
            self::Plausible => 2,
            self::Hypothesis => 0,
        };
    }

    public function rank(): int
    {
        return match ($this) {
            self::Sourced => 3,
            self::Plausible => 2,
            self::Hypothesis => 1,
        };
    }
}
