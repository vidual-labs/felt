<?php

declare(strict_types=1);

namespace App\Connectors\Data;

final readonly class ReachEstimate
{
    public function __construct(
        public int $lower,
        public int $upper,
    ) {}
}
