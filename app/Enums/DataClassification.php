<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Classification of data that may be sent to a language model.
 *
 * - Public: researched from public sources. May be sent to the cloud model.
 * - ClientConfidential: provided by the client or derived from client data. Local model only.
 */
enum DataClassification: string
{
    use HasOptions;

    case Public = 'public';
    case ClientConfidential = 'client_confidential';

    public function label(): string
    {
        return match ($this) {
            self::Public => 'Public',
            self::ClientConfidential => 'Client confidential',
        };
    }

    public function allowsCloud(): bool
    {
        return $this === self::Public;
    }

    /**
     * The most restrictive classification among the given ones. An empty list is public.
     */
    public static function highest(self ...$classifications): self
    {
        foreach ($classifications as $classification) {
            if ($classification === self::ClientConfidential) {
                return self::ClientConfidential;
            }
        }

        return self::Public;
    }
}
