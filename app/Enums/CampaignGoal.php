<?php

declare(strict_types=1);

namespace App\Enums;

enum CampaignGoal: string
{
    use HasOptions;

    case Sales = 'sales';
    case Leads = 'leads';
    case Recruiting = 'recruiting';
    case Awareness = 'awareness';
    case MembersDonations = 'members_donations';
    case AppInstalls = 'app_installs';
    case EventAttendance = 'event_attendance';

    public function label(): string
    {
        return match ($this) {
            self::Sales => 'Sales',
            self::Leads => 'Leads',
            self::Recruiting => 'Recruiting / employer branding',
            self::Awareness => 'Awareness / branding',
            self::MembersDonations => 'Members / donations',
            self::AppInstalls => 'App installs',
            self::EventAttendance => 'Event attendance',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Sales => 'Online or in-store purchases.',
            self::Leads => 'Enquiries, demo or quote requests.',
            self::Recruiting => 'Job applications (Meta employment rules apply).',
            self::Awareness => 'Reach and recall in the target group.',
            self::MembersDonations => 'New members, donors or supporters.',
            self::AppInstalls => 'Installs of a mobile app.',
            self::EventAttendance => 'Registrations or tickets for an event.',
        };
    }
}
