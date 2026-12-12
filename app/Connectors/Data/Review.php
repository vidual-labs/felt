<?php

declare(strict_types=1);

namespace App\Connectors\Data;

/**
 * A public review. Author names are deliberately not stored.
 */
final readonly class Review
{
    public function __construct(
        public int $rating,
        public string $text,
        public ?string $publishedAt = null,
    ) {}
}
