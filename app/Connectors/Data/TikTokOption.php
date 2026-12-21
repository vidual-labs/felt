<?php

declare(strict_types=1);

namespace App\Connectors\Data;

/**
 * One TikTok targeting option: an interest category, an action category (behaviour), a location or a language.
 *
 * type: interest, video_interaction, creator_interaction, country, province, city or language.
 * countryCode is set for locations (ISO 3166-1 alpha-2).
 */
final readonly class TikTokOption
{
    public function __construct(
        public string $id,
        public string $name,
        public string $type,
        public ?string $countryCode = null,
    ) {}
}
