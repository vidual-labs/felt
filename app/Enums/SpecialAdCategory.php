<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Meta special ad categories. Values match the Marketing API identifiers.
 */
enum SpecialAdCategory: string
{
    use HasOptions;

    case Employment = 'EMPLOYMENT';
    case Housing = 'HOUSING';
    case FinancialProducts = 'FINANCIAL_PRODUCTS_SERVICES';
    case SocialIssuesPolitics = 'ISSUES_ELECTIONS_POLITICS';

    public function label(): string
    {
        return match ($this) {
            self::Employment => 'Employment',
            self::Housing => 'Housing',
            self::FinancialProducts => 'Financial products and services',
            self::SocialIssuesPolitics => 'Social issues, elections or politics',
        };
    }

    /**
     * Whether Meta restricts detailed targeting (age, gender, postal codes, lookalikes) for this category.
     */
    public function restrictsDetailedTargeting(): bool
    {
        return $this !== self::SocialIssuesPolitics;
    }
}
