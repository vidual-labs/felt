<?php

declare(strict_types=1);

namespace App\Research;

use App\Models\Source;

interface SourceHandler
{
    /**
     * Run the source and store its signals.
     *
     * @return int number of signals created
     */
    public function handle(Source $source): int;

    /**
     * Whether the underlying connector (or model) is a fake.
     */
    public function usesFake(): bool;
}
