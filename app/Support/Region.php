<?php

declare(strict_types=1);

namespace App\Support;

use InvalidArgumentException;

/**
 * A target region of a project.
 *
 * Types:
 * - country:      a whole country (country code)
 * - region:       a named region/state within a country (label, country code)
 * - city:         a city, optionally with a radius
 * - radius:       a point with a radius in km (hyperlocal)
 * - postal_codes: a list of postal codes within a country
 */
final readonly class Region
{
    public const TYPES = ['country', 'region', 'city', 'radius', 'postal_codes'];

    /**
     * @param  list<string>  $postalCodes
     */
    public function __construct(
        public string $type,
        public string $label,
        public string $country,
        public ?float $latitude = null,
        public ?float $longitude = null,
        public ?int $radiusKm = null,
        public array $postalCodes = [],
    ) {
        if (! in_array($type, self::TYPES, true)) {
            throw new InvalidArgumentException("Unknown region type [{$type}].");
        }
        if (strlen($country) !== 2) {
            throw new InvalidArgumentException('Country must be an ISO 3166-1 alpha-2 code.');
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $postalCodes = $data['postal_codes'] ?? [];
        if (is_string($postalCodes)) {
            $postalCodes = preg_split('/[\s,;]+/', $postalCodes, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        }

        return new self(
            type: (string) ($data['type'] ?? 'country'),
            label: trim((string) ($data['label'] ?? '')),
            country: strtoupper(trim((string) ($data['country'] ?? 'DE'))),
            latitude: isset($data['latitude']) && $data['latitude'] !== '' ? (float) $data['latitude'] : null,
            longitude: isset($data['longitude']) && $data['longitude'] !== '' ? (float) $data['longitude'] : null,
            radiusKm: isset($data['radius_km']) && $data['radius_km'] !== '' ? (int) $data['radius_km'] : null,
            postalCodes: array_values(array_map('strval', (array) $postalCodes)),
        );
    }

    /**
     * @return array{type: string, label: string, country: string, latitude: float|null, longitude: float|null, radius_km: int|null, postal_codes: list<string>}
     */
    public function toArray(): array
    {
        return [
            'type' => $this->type,
            'label' => $this->label,
            'country' => $this->country,
            'latitude' => $this->latitude,
            'longitude' => $this->longitude,
            'radius_km' => $this->radiusKm,
            'postal_codes' => $this->postalCodes,
        ];
    }

    public function describe(): string
    {
        return match ($this->type) {
            'country' => $this->label !== '' ? $this->label : $this->country,
            'radius', 'city' => $this->radiusKm !== null
                ? sprintf('%s (+%d km)', $this->label, $this->radiusKm)
                : $this->label,
            'postal_codes' => sprintf('%s: %s', $this->label !== '' ? $this->label : 'Postal codes', implode(', ', $this->postalCodes)),
            default => sprintf('%s, %s', $this->label, $this->country),
        };
    }
}
