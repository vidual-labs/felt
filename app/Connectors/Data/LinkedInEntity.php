<?php

declare(strict_types=1);

namespace App\Connectors\Data;

/**
 * One LinkedIn ad targeting entity, e.g. urn:li:title:123 "Head of Logistics" in the facet "titles".
 */
final readonly class LinkedInEntity
{
    public function __construct(
        public string $urn,
        public string $name,
        public string $facet,
    ) {}
}
