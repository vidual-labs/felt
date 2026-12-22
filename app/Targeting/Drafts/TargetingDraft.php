<?php

declare(strict_types=1);

namespace App\Targeting\Drafts;

use App\Support\ArrayReader;

/**
 * The model's targeting suggestion for one persona (resources/schemas/llm/targeting_draft.json).
 * Nothing in it is validated against a platform yet; that is what the spec builders do.
 */
final readonly class TargetingDraft
{
    public function __construct(
        public MetaDraft $meta,
        public GoogleDraft $google,
        public ?LinkedInDraft $linkedIn,
        public ?TikTokDraft $tikTok,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $reader = new ArrayReader($data);
        $linkedIn = $reader->nullableObject('linkedin');
        $tikTok = $reader->nullableObject('tiktok');

        return new self(
            MetaDraft::read($reader->object('meta')),
            GoogleDraft::read($reader->object('google')),
            $linkedIn !== null ? LinkedInDraft::read($linkedIn) : null,
            $tikTok !== null ? TikTokDraft::read($tikTok) : null,
        );
    }
}
