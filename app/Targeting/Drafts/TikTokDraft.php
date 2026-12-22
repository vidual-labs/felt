<?php

declare(strict_types=1);

namespace App\Targeting\Drafts;

use App\Support\ArrayReader;

/**
 * The "tiktok" part of a targeting draft. The defaults describe broad targeting, used when the model sent none.
 */
final readonly class TikTokDraft
{
    /**
     * @param  list<string>  $interestTerms
     * @param  list<string>  $videoInteractionTerms
     * @param  list<string>  $creatorInteractionTerms
     * @param  array{enabled: bool, rationale: string}  $targetingExpansion
     */
    public function __construct(
        public array $interestTerms = [],
        public array $videoInteractionTerms = [],
        public array $creatorInteractionTerms = [],
        public array $targetingExpansion = ['enabled' => false, 'rationale' => ''],
        public string $rationale = '',
    ) {}

    public static function read(ArrayReader $data): self
    {
        $expansion = $data->object('targeting_expansion');

        return new self(
            interestTerms: $data->terms('interest_terms'),
            videoInteractionTerms: $data->terms('video_interaction_terms'),
            creatorInteractionTerms: $data->terms('creator_interaction_terms'),
            targetingExpansion: ['enabled' => $expansion->bool('enabled'), 'rationale' => $expansion->string('rationale')],
            rationale: $data->string('rationale'),
        );
    }
}
