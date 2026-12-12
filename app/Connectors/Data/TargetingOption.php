<?php

declare(strict_types=1);

namespace App\Connectors\Data;

final readonly class TargetingOption
{
    /**
     * @param  'interests'|'behaviors'  $type
     * @param  list<string>  $path
     */
    public function __construct(
        public string $id,
        public string $name,
        public string $type,
        public array $path = [],
        public ?int $audienceLower = null,
        public ?int $audienceUpper = null,
    ) {}
}
