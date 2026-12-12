<?php

declare(strict_types=1);

namespace App\Enums;

enum ProjectStatus: string
{
    use HasOptions;

    case Draft = 'draft';
    case Researching = 'researching';
    case Researched = 'researched';
    case GeneratingPersonas = 'generating_personas';
    case PersonasReady = 'personas_ready';
    case BuildingSpec = 'building_spec';
    case Ready = 'ready';
    case Failed = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draft',
            self::Researching => 'Researching',
            self::Researched => 'Research done',
            self::GeneratingPersonas => 'Generating personas',
            self::PersonasReady => 'Personas ready',
            self::BuildingSpec => 'Building targeting spec',
            self::Ready => 'Ready',
            self::Failed => 'Failed',
        };
    }

    public function isBusy(): bool
    {
        return in_array($this, [self::Researching, self::GeneratingPersonas, self::BuildingSpec], true);
    }
}
