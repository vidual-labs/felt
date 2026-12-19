<?php

declare(strict_types=1);

namespace App\Fakes;

/**
 * Deterministic TikTok targeting data for the fake connector and the fake model.
 *
 * Everything here is invented demo data. Every id starts with "990", so it can never be mistaken for a real
 * TikTok id. Category names follow the style of TikTok's interest and action categories.
 */
final class FakeTikTokCatalog
{
    /**
     * Interest categories: [id, name].
     *
     * @var list<array{0: string, 1: string}>
     */
    public const INTERESTS = [
        ['990401', 'Food & Beverage'], ['990402', 'Cooking'], ['990403', 'Drinks'], ['990404', 'Wine'],
        ['990405', 'Restaurants & Dining'], ['990406', 'Nightlife'], ['990407', 'Travel'], ['990408', 'Fashion & Accessories'],
        ['990409', 'Shoes'], ['990410', 'Beauty & Personal Care'], ['990411', 'Home & Garden'], ['990412', 'Interior Design'],
        ['990413', 'Sports & Outdoors'], ['990414', 'Fitness'], ['990415', 'Yoga'], ['990416', 'Healthy Eating'],
        ['990417', 'Education'], ['990418', 'Online Learning'], ['990419', 'Careers'], ['990420', 'Tech & Electronics'],
        ['990421', 'Apps'], ['990422', 'Games'], ['990423', 'Business Services'], ['990424', 'Small Business'],
        ['990425', 'Pets'], ['990426', 'Family & Parenting'], ['990427', 'Charity & Volunteering'], ['990428', 'Sustainability'],
        ['990429', 'Shopping'], ['990430', 'Discounts & Deals'], ['990431', 'Local Events'], ['990432', 'Music'],
        ['990433', 'Vehicles & Transportation'], ['990434', 'Financial Services'], ['990435', 'Religion & Spirituality'],
        ['990436', 'Elderly Care'], ['990437', 'Nursing'], ['990438', 'Logistics & Delivery'], ['990439', 'Fast Food'],
    ];

    /**
     * Action categories (videos or creators people interacted with): [id, name]. TikTok uses the same
     * categories for both scenes; the scene is chosen per targeting rule.
     *
     * @var list<array{0: string, 1: string}>
     */
    public const ACTIONS = [
        ['990501', 'Food & Drink'], ['990502', 'Cooking & Recipes'], ['990503', 'Travel'], ['990504', 'Fashion'],
        ['990505', 'Beauty'], ['990506', 'Home & Garden'], ['990507', 'Fitness & Workouts'], ['990508', 'Sports'],
        ['990509', 'Education & Learning'], ['990510', 'Career Tips'], ['990511', 'Technology'], ['990512', 'Gaming'],
        ['990513', 'Business & Finance'], ['990514', 'Pets & Animals'], ['990515', 'Family & Parenting'],
        ['990516', 'Life Hacks'], ['990517', 'Social Good'], ['990518', 'Shopping & Hauls'], ['990519', 'Nightlife & Parties'],
        ['990520', 'Healthcare Workers'],
    ];

    /**
     * Locations: [id, name, type, country code, aliases].
     *
     * @var list<array{0: string, 1: string, 2: string, 3: string, 4: list<string>}>
     */
    public const LOCATIONS = [
        ['990601', 'Germany', 'country', 'DE', ['Deutschland']], ['990602', 'Austria', 'country', 'AT', ['Österreich']],
        ['990603', 'Switzerland', 'country', 'CH', ['Schweiz']],
        ['990611', 'Bavaria', 'province', 'DE', ['Bayern']], ['990612', 'North Rhine-Westphalia', 'province', 'DE', ['Nordrhein-Westfalen', 'NRW']],
        ['990613', 'Baden-Württemberg', 'province', 'DE', []], ['990614', 'Lower Saxony', 'province', 'DE', ['Niedersachsen']],
        ['990615', 'Hesse', 'province', 'DE', ['Hessen']], ['990616', 'Saxony', 'province', 'DE', ['Sachsen']],
        ['990617', 'Vienna', 'province', 'AT', ['Wien']], ['990618', 'Upper Austria', 'province', 'AT', ['Oberösterreich']],
        ['990619', 'Zurich', 'province', 'CH', ['Zürich']],
        ['990621', 'Berlin', 'city', 'DE', []], ['990622', 'Hamburg', 'city', 'DE', []], ['990623', 'Munich', 'city', 'DE', ['München', 'Muenchen']],
        ['990624', 'Cologne', 'city', 'DE', ['Köln', 'Koeln']], ['990625', 'Frankfurt', 'city', 'DE', ['Frankfurt am Main']],
        ['990626', 'Stuttgart', 'city', 'DE', []], ['990627', 'Düsseldorf', 'city', 'DE', ['Duesseldorf']], ['990628', 'Leipzig', 'city', 'DE', []],
        ['990629', 'Nuremberg', 'city', 'DE', ['Nürnberg', 'Nuernberg']], ['990630', 'Hanover', 'city', 'DE', ['Hannover']],
        ['990631', 'Graz', 'city', 'AT', []], ['990632', 'Linz', 'city', 'AT', []], ['990633', 'Salzburg', 'city', 'AT', []],
        ['990634', 'Basel', 'city', 'CH', []], ['990635', 'Bern', 'city', 'CH', []], ['990636', 'Geneva', 'city', 'CH', ['Genf', 'Genève']],
    ];

    /** Fake TikTok users (18+) per location id; places not listed use CITY_USERS. */
    public const USERS = [
        '990601' => 21_000_000, '990602' => 2_300_000, '990603' => 2_400_000,
        '990611' => 3_300_000, '990612' => 4_600_000, '990613' => 2_800_000, '990614' => 2_000_000, '990615' => 1_600_000,
        '990616' => 1_000_000, '990617' => 750_000, '990618' => 400_000, '990619' => 520_000,
        '990621' => 1_300_000, '990622' => 700_000, '990623' => 600_000,
    ];

    public const CITY_USERS = 220_000;

    /**
     * Languages: [code, name].
     *
     * @var list<array{0: string, 1: string}>
     */
    public const LANGUAGES = [['de', 'German'], ['en', 'English'], ['fr', 'French'], ['it', 'Italian'], ['es', 'Spanish'], ['tr', 'Turkish']];

    /**
     * TikTok draft terms per topic for the fake model. Interests contain one near miss (replaced by
     * validation) and one invented term (dropped).
     *
     * @var array<string, array{interests: list<string>, videos: list<string>, creators: list<string>}>
     */
    public const TOPICS = [
        'hospitality' => ['interests' => ['Wine', 'Restaurants & Dining', 'Nightlife', 'Drink', 'Weinbar-Szene'], 'videos' => ['Food & Drink', 'Nightlife & Parties'], 'creators' => ['Food & Drink']],
        'industrial' => ['interests' => ['Logistics & Delivery', 'Tech & Electronics', 'Careers', 'Career', 'Staplerfahrer-Community'], 'videos' => ['Technology', 'Career Tips'], 'creators' => ['Career Tips']],
        'care' => ['interests' => ['Nursing', 'Elderly Care', 'Careers', 'Career', 'Pflege-Talente'], 'videos' => ['Healthcare Workers', 'Career Tips'], 'creators' => ['Healthcare Workers']],
        'software' => ['interests' => ['Apps', 'Tech & Electronics', 'Business Services', 'App', 'SaaS-Nerds'], 'videos' => ['Technology', 'Business & Finance'], 'creators' => ['Technology']],
        'nonprofit' => ['interests' => ['Charity & Volunteering', 'Sustainability', 'Local Events', 'Volunteering', 'Spenden-Community'], 'videos' => ['Social Good'], 'creators' => ['Social Good']],
        'education' => ['interests' => ['Online Learning', 'Education', 'Careers', 'Career', 'Weiterbildungs-Fans'], 'videos' => ['Education & Learning', 'Career Tips'], 'creators' => ['Education & Learning']],
        'retail' => ['interests' => ['Fashion & Accessories', 'Shoes', 'Shopping', 'Fashion', 'Boutique-Liebhaber'], 'videos' => ['Fashion', 'Shopping & Hauls'], 'creators' => ['Fashion']],
        'fitness' => ['interests' => ['Fitness', 'Yoga', 'Healthy Eating', 'Workout', 'Studio-Neulinge'], 'videos' => ['Fitness & Workouts', 'Sports'], 'creators' => ['Fitness & Workouts']],
        'general' => ['interests' => ['Shopping', 'Local Events', 'Small Business', 'Event', 'Lokale-Entdecker'], 'videos' => ['Life Hacks'], 'creators' => ['Life Hacks']],
    ];

    /**
     * @return array{interests: list<string>, videos: list<string>, creators: list<string>}
     */
    public static function topic(string $topic): array
    {
        return self::TOPICS[$topic] ?? self::TOPICS['general'];
    }
}
