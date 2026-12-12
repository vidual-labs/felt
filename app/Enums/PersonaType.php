<?php

declare(strict_types=1);

namespace App\Enums;

enum PersonaType: string
{
    use HasOptions;

    case Buyer = 'buyer';
    case DecisionMaker = 'decision_maker';
    case User = 'user';
    case Influencer = 'influencer';
    case Gatekeeper = 'gatekeeper';
    case Applicant = 'applicant';
    case Multiplier = 'multiplier';
    case ExistingCustomer = 'existing_customer';
    case Negative = 'negative';

    public function label(): string
    {
        return match ($this) {
            self::Buyer => 'Buyer / end customer',
            self::DecisionMaker => 'Decision maker',
            self::User => 'User',
            self::Influencer => 'Influencer',
            self::Gatekeeper => 'Gatekeeper',
            self::Applicant => 'Applicant',
            self::Multiplier => 'Multiplier',
            self::ExistingCustomer => 'Existing customer',
            self::Negative => 'Negative persona',
        };
    }

    public function isNegative(): bool
    {
        return $this === self::Negative;
    }

    public function isBuyingCenterRole(): bool
    {
        return in_array($this, [self::DecisionMaker, self::User, self::Influencer, self::Gatekeeper], true);
    }
}
