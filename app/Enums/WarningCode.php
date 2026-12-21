<?php

declare(strict_types=1);

namespace App\Enums;

enum WarningCode: string
{
    use HasOptions;

    case SpecialAdCategory = 'special_ad_category';
    case SensitiveAttributeExcluded = 'sensitive_attribute_excluded';
    case InterestReplaced = 'interest_replaced';
    case InterestDropped = 'interest_dropped';
    case AudienceTooSmall = 'audience_too_small';
    case AudienceTooBroad = 'audience_too_broad';
    case ReachUnavailable = 'reach_unavailable';
    case LookalikeSeedTooSmall = 'lookalike_seed_too_small';
    case PersonaOverlap = 'persona_overlap';
    case LowSearchVolume = 'low_search_volume';
    case HypothesisHeavy = 'hypothesis_heavy';
    case SourceFailed = 'source_failed';
    case BriefingNotUsed = 'briefing_not_used';
    case CustomerDataStatisticsOnly = 'customer_data_statistics_only';
    case CustomerRegions = 'customer_regions';
    case CustomerSegmentNotCovered = 'customer_segment_not_covered';
    case LinkedInOptionReplaced = 'linkedin_option_replaced';
    case LinkedInOptionDropped = 'linkedin_option_dropped';
    case LinkedInLocationUnresolved = 'linkedin_location_unresolved';
    case LinkedInNotConfigured = 'linkedin_not_configured';
    case CustomerListTooSmall = 'customer_list_too_small';
    case CustomerListSegmentsUnavailable = 'customer_list_segments_unavailable';
    case TikTokOptionReplaced = 'tiktok_option_replaced';
    case TikTokOptionDropped = 'tiktok_option_dropped';
    case TikTokLocationUnresolved = 'tiktok_location_unresolved';
    case TikTokNotConfigured = 'tiktok_not_configured';
    case TikTokNotAllowed = 'tiktok_not_allowed';

    public function label(): string
    {
        return match ($this) {
            self::SpecialAdCategory => 'Special ad category',
            self::SensitiveAttributeExcluded => 'Sensitive attribute excluded',
            self::InterestReplaced => 'Interest replaced',
            self::InterestDropped => 'Interest dropped',
            self::AudienceTooSmall => 'Audience too small',
            self::AudienceTooBroad => 'Audience too broad',
            self::ReachUnavailable => 'Reach estimate unavailable',
            self::LookalikeSeedTooSmall => 'Lookalike seed too small',
            self::PersonaOverlap => 'Persona overlap',
            self::LowSearchVolume => 'Low search volume',
            self::HypothesisHeavy => 'Mostly hypotheses',
            self::SourceFailed => 'Source failed',
            self::BriefingNotUsed => 'Briefing not used',
            self::CustomerDataStatisticsOnly => 'Customer data: statistics only',
            self::CustomerRegions => 'Where customers are',
            self::CustomerSegmentNotCovered => 'Customer segment not covered',
            self::LinkedInOptionReplaced => 'LinkedIn option replaced',
            self::LinkedInOptionDropped => 'LinkedIn option dropped',
            self::LinkedInLocationUnresolved => 'LinkedIn location not found',
            self::LinkedInNotConfigured => 'LinkedIn not configured',
            self::CustomerListTooSmall => 'Customer list too small',
            self::CustomerListSegmentsUnavailable => 'No per-segment customer lists',
            self::TikTokOptionReplaced => 'TikTok option replaced',
            self::TikTokOptionDropped => 'TikTok option dropped',
            self::TikTokLocationUnresolved => 'TikTok location not found',
            self::TikTokNotConfigured => 'TikTok not configured',
            self::TikTokNotAllowed => 'TikTok not allowed',
        };
    }
}
