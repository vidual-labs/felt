<?php

declare(strict_types=1);

namespace App\Enums;

enum Platform: string
{
    use HasOptions;

    case Meta = 'meta';
    case Google = 'google';
    case LinkedIn = 'linkedin';

    public function label(): string
    {
        return match ($this) {
            self::Meta => 'Meta',
            self::Google => 'Google',
            self::LinkedIn => 'LinkedIn',
        };
    }
}
