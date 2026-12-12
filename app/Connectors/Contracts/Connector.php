<?php

declare(strict_types=1);

namespace App\Connectors\Contracts;

interface Connector
{
    /**
     * True for the deterministic fake implementation (no live API call).
     */
    public function isFake(): bool;
}
