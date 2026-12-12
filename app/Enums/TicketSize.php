<?php

declare(strict_types=1);

namespace App\Enums;

enum TicketSize: string
{
    use HasOptions;

    case Low = 'low';
    case Medium = 'medium';
    case High = 'high';

    public function label(): string
    {
        return match ($this) {
            self::Low => 'Low',
            self::Medium => 'Medium',
            self::High => 'High',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Low => 'Up to about 100 € per purchase.',
            self::Medium => 'About 100 € to 2,000 €.',
            self::High => 'Above about 2,000 €, or long contracts.',
        };
    }
}
