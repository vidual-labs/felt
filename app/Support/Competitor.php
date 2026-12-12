<?php

declare(strict_types=1);

namespace App\Support;

final readonly class Competitor
{
    public function __construct(
        public string $name,
        public ?string $website = null,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $website = trim((string) ($data['website'] ?? ''));

        return new self(trim((string) ($data['name'] ?? '')), $website !== '' ? $website : null);
    }

    /**
     * @return array{name: string, website: string|null}
     */
    public function toArray(): array
    {
        return ['name' => $this->name, 'website' => $this->website];
    }
}
