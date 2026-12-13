<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Targeting\SensitiveAttributeGuard;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SensitiveAttributeGuardTest extends TestCase
{
    /** @return array<string, array{string, list<string>, string|null}> */
    public static function cases(): array
    {
        return [
            'health term' => ['Diabetes mellitus', [], 'health'],
            'german health term' => ['Demenz Angehörige', [], 'health'],
            'religion' => ['Christianity', [], 'religion'],
            'politics' => ['Political party', [], 'politics'],
            'sexual orientation' => ['LGBT community', [], 'sexual_orientation'],
            'ethnicity' => ['Hispanic culture', [], 'ethnicity'],
            'sensitive taxonomy path' => ['Wellness retreats', ['Interests', 'Health'], 'health'],
            'ordinary interest' => ['Natural wine', ['Interests', 'Food and drink'], null],
            'nursing as a profession' => ['Nursing', ['Interests', 'Business and industry', 'Health care'], null],
            'motorsport is not ethnicity' => ['Race cars', [], null],
            'substring inside a word is ignored' => ['Policyholders', [], null],
            'german compound: cancer' => ['Brustkrebs Vorsorge', [], 'health'],
            'german compound: illness' => ['Herzerkrankung', [], 'health'],
            'german compound: addiction' => ['Alkoholsucht Hilfe', [], 'health'],
            'german compound: church' => ['Freikirche Leipzig', [], 'religion'],
            'german compound: party' => ['Volkspartei', [], 'politics'],
            '"gesucht" is not addiction' => ['Pflegekraft gesucht', [], null],
            '"besucht" is not addiction' => ['Gut besuchte Weinbar', [], null],
            'german sexual orientation' => ['Homosexuelle Singles', [], 'sexual_orientation'],
            'german religion' => ['Jüdisches Leben', [], 'religion'],
            'halal' => ['Halal food', [], 'religion'],
            'german health: hearing aids' => ['Hörgeräte', [], 'health'],
            'german health: fertility' => ['Kinderwunsch', [], 'health'],
            'weight loss' => ['Abnehmen ohne Diät', [], 'health'],
            'german ethnicity' => ['Flüchtlinge', [], 'ethnicity'],
            'trade union' => ['Gewerkschaftsmitglieder', [], 'trade_union'],
            '"Abnehmer" is a buyer' => ['Abnehmer im Großhandel', [], null],
            '"Verdienst" is income' => ['Verdienstmöglichkeiten', [], null],
            '"Std." is hours' => ['24 Std. Service', [], null],
            'trans fat is food' => ['Trans fat free snacks', [], null],
        ];
    }

    /** @param list<string> $path */
    #[DataProvider('cases')]
    public function test_it_flags_sensitive_segments(string $name, array $path, ?string $expected): void
    {
        $this->assertSame($expected, (new SensitiveAttributeGuard)->check($name, $path));
    }
}
