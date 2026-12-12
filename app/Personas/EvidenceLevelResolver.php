<?php

declare(strict_types=1);

namespace App\Personas;

use App\Enums\EvidenceLevel;

/**
 * Enforces the evidence rules on what the model claims. Levels are only ever downgraded:
 * - sourced needs at least one valid linked signal
 * - plausible needs at least two valid linked signals
 * - anything that does not meet its claim becomes a hypothesis
 */
final class EvidenceLevelResolver
{
    /**
     * @param  list<int>  $claimedSignalIds  signal ids the model referenced
     * @param  array<int, true>  $allowedSignalIds  ids of signals that exist and were shown to the model
     * @return array{level: EvidenceLevel, signal_ids: list<int>, downgraded: bool}
     */
    public function resolve(EvidenceLevel $claimed, array $claimedSignalIds, array $allowedSignalIds): array
    {
        $valid = array_values(array_unique(array_filter(
            array_map('intval', $claimedSignalIds),
            static fn (int $id): bool => isset($allowedSignalIds[$id]),
        )));

        $level = count($valid) >= $claimed->minimumSignals() ? $claimed : EvidenceLevel::Hypothesis;

        return [
            'level' => $level,
            'signal_ids' => $valid,
            'downgraded' => $level !== $claimed,
        ];
    }
}
