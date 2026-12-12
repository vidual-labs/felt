<?php

declare(strict_types=1);

namespace App\Enums;

enum SignalKind: string
{
    use HasOptions;

    case Offer = 'offer';
    case Audience = 'audience';
    case PainPoint = 'pain_point';
    case Motivation = 'motivation';
    case Objection = 'objection';
    case Keyword = 'keyword';
    case CompetitorAd = 'competitor_ad';
    case Review = 'review';
    case Demographic = 'demographic';
    case Channel = 'channel';
    case Trend = 'trend';
    case CustomerData = 'customer_data';

    public function label(): string
    {
        return match ($this) {
            self::Offer => 'Offer',
            self::Audience => 'Audience',
            self::PainPoint => 'Pain point',
            self::Motivation => 'Motivation',
            self::Objection => 'Objection',
            self::Keyword => 'Keyword',
            self::CompetitorAd => 'Competitor ad',
            self::Review => 'Review',
            self::Demographic => 'Demographic',
            self::Channel => 'Channel',
            self::Trend => 'Trend',
            self::CustomerData => 'Customer data',
        };
    }
}
