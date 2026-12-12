<?php

declare(strict_types=1);

namespace App\Enums;

enum DecisionMode: string
{
    use HasOptions;

    case Impulse = 'impulse';
    case Considered = 'considered';
    case Complex = 'complex';

    public function label(): string
    {
        return match ($this) {
            self::Impulse => 'Impulse',
            self::Considered => 'Considered',
            self::Complex => 'Complex (buying center)',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Impulse => 'Decided in minutes, often on mobile.',
            self::Considered => 'Compared and researched over days or weeks.',
            self::Complex => 'Several people decide over weeks or months.',
        };
    }
}
