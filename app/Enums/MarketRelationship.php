<?php

declare(strict_types=1);

namespace App\Enums;

enum MarketRelationship: string
{
    use HasOptions;

    case B2C = 'b2c';
    case B2B = 'b2b';
    case B2B2C = 'b2b2c';
    case B2G = 'b2g';
    case NonProfit = 'non_profit';

    public function label(): string
    {
        return match ($this) {
            self::B2C => 'B2C',
            self::B2B => 'B2B',
            self::B2B2C => 'B2B2C',
            self::B2G => 'B2G / public sector',
            self::NonProfit => 'Non-profit',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::B2C => 'Selling to consumers.',
            self::B2B => 'Selling to companies; decisions involve roles.',
            self::B2B2C => 'Selling through partners or retailers to consumers.',
            self::B2G => 'Selling to public authorities and institutions.',
            self::NonProfit => 'Members, donors and volunteers instead of customers.',
        };
    }
}
