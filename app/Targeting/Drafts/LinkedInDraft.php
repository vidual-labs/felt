<?php

declare(strict_types=1);

namespace App\Targeting\Drafts;

use App\Support\ArrayReader;

/**
 * The "linkedin" part of a targeting draft.
 */
final readonly class LinkedInDraft
{
    /**
     * @param  list<string>  $jobTitleTerms
     * @param  list<string>  $skillTerms
     * @param  list<string>  $jobFunctionTerms
     * @param  list<string>  $seniorityTerms
     * @param  list<string>  $industryTerms
     * @param  list<string>  $companySizeTerms
     * @param  list<string>  $exclusionTitleTerms
     * @param  array{enabled: bool, rationale: string}  $audienceExpansion
     */
    public function __construct(
        public array $jobTitleTerms,
        public array $skillTerms,
        public array $jobFunctionTerms,
        public array $seniorityTerms,
        public array $industryTerms,
        public array $companySizeTerms,
        public array $exclusionTitleTerms,
        public array $audienceExpansion,
        public string $rationale,
    ) {}

    public static function read(ArrayReader $data): self
    {
        $expansion = $data->object('audience_expansion');

        return new self(
            jobTitleTerms: $data->terms('job_title_terms'),
            skillTerms: $data->terms('skill_terms'),
            jobFunctionTerms: $data->terms('job_function_terms'),
            seniorityTerms: $data->terms('seniority_terms'),
            industryTerms: $data->terms('industry_terms'),
            companySizeTerms: $data->terms('company_size_terms'),
            exclusionTitleTerms: $data->terms('exclusion_title_terms'),
            audienceExpansion: ['enabled' => $expansion->bool('enabled'), 'rationale' => $expansion->string('rationale')],
            rationale: $data->string('rationale'),
        );
    }
}
