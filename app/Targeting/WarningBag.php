<?php

declare(strict_types=1);

namespace App\Targeting;

use App\Enums\Platform;
use App\Enums\WarningCode;
use App\Enums\WarningSeverity;

/**
 * Collects warnings while a spec is built.
 */
final class WarningBag
{
    /** @var list<array{code: WarningCode, severity: WarningSeverity, platform: Platform|null, persona_id: string|null, message: string, context: array<string, mixed>}> */
    private array $warnings = [];

    /**
     * @param  array<string, mixed>  $context
     */
    public function add(WarningCode $code, WarningSeverity $severity, string $message, ?Platform $platform = null, ?string $personaId = null, array $context = []): void
    {
        $this->warnings[] = [
            'code' => $code,
            'severity' => $severity,
            'platform' => $platform,
            'persona_id' => $personaId,
            'message' => $message,
            'context' => $context,
        ];
    }

    /**
     * @return list<array{code: WarningCode, severity: WarningSeverity, platform: Platform|null, persona_id: string|null, message: string, context: array<string, mixed>}>
     */
    public function all(): array
    {
        $warnings = $this->warnings;
        usort($warnings, static fn (array $a, array $b): int => $b['severity']->rank() <=> $a['severity']->rank());

        return $warnings;
    }

    /**
     * Representation inside the spec JSON.
     *
     * @return list<array{code: string, severity: string, platform: string|null, persona_id: string|null, message: string}>
     */
    public function toSpec(): array
    {
        return array_map(static fn (array $w): array => [
            'code' => $w['code']->value,
            'severity' => $w['severity']->value,
            'platform' => $w['platform']?->value,
            'persona_id' => $w['persona_id'],
            'message' => $w['message'],
        ], $this->all());
    }
}
