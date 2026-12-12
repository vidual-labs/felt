<?php

declare(strict_types=1);

namespace App\Enums;

enum Reach: string
{
    use HasOptions;

    case Hyperlocal = 'hyperlocal';
    case Regional = 'regional';
    case National = 'national';
    case Dach = 'dach';
    case International = 'international';

    public function label(): string
    {
        return match ($this) {
            self::Hyperlocal => 'Hyperlocal (radius)',
            self::Regional => 'Regional',
            self::National => 'National',
            self::Dach => 'DACH',
            self::International => 'International',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Hyperlocal => 'A radius of a few kilometres around a location.',
            self::Regional => 'A city region or federal state.',
            self::National => 'One country.',
            self::Dach => 'Germany, Austria and Switzerland.',
            self::International => 'Several countries beyond DACH.',
        };
    }
}
