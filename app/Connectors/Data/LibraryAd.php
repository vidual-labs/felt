<?php

declare(strict_types=1);

namespace App\Connectors\Data;

final readonly class LibraryAd
{
    /**
     * @param  list<string>  $platforms
     */
    public function __construct(
        public string $id,
        public string $pageName,
        public string $body,
        public ?string $title,
        public string $snapshotUrl,
        public ?string $startedAt,
        public array $platforms = [],
    ) {}
}
