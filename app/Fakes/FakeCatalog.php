<?php

declare(strict_types=1);

namespace App\Fakes;

/**
 * Deterministic knowledge used by the fake connectors and the fake model.
 *
 * Everything here is invented demo data. Fake Meta ids start with "990" so they can never be
 * mistaken for real Marketing API ids.
 */
final class FakeCatalog
{
    /**
     * Topic detection keywords (lower case stems, German and English).
     *
     * @var array<string, list<string>>
     */
    public const TOPIC_KEYWORDS = [
        'hospitality' => ['wein', 'wine', 'vino', 'vinothek', 'enoteca', 'bar', 'restaurant', 'café', 'cafe', 'kaffee', 'coffee', 'gastro', 'küche', 'food', 'tapas', 'bistro', 'hotel'],
        'industrial' => ['förder', 'maschin', 'industrie', 'anlagen', 'intralogistik', 'logistik', 'produktion', 'manufactur', 'conveyor', 'automation', 'lager'],
        'care' => ['pflege', 'care', 'nurse', 'kranken', 'klinik', 'senior', 'ambulant', 'altenpflege', 'physio'],
        'software' => ['software', 'saas', 'plattform', 'platform', 'cloud', 'digital', 'app '],
        'nonprofit' => ['spende', 'verein', 'stiftung', 'donation', 'charity', 'ehrenamt', 'mitglied'],
        'education' => ['kurs', 'weiterbildung', 'akademie', 'seminar', 'schule', 'course', 'training'],
        'retail' => ['mode', 'fashion', 'shop', 'schuh', 'bekleidung', 'möbel', 'store'],
        'fitness' => ['fitness', 'yoga', 'gym', 'sport', 'studio'],
    ];

    /**
     * Topic data used by the fake model. "interest_terms" deliberately contain one near miss
     * (replaced by validation) and one invented term (dropped by validation).
     *
     * @var array<string, array{interest_terms: list<string>, behavior_terms: list<string>, exclusion_terms: list<string>, in_market: list<string>, affinity: list<string>, review_positive: list<string>, review_negative: list<string>, motivations: list<string>, pain_points: list<string>, channels: list<string>}>
     */
    public const TOPICS = [
        'hospitality' => [
            'interest_terms' => ['Wine', 'Wine tasting', 'Natural wines', 'Fine dining', 'Gourmet', 'Weinbar-Stammgäste'],
            'behavior_terms' => ['Frequent travelers', 'Engaged shoppers'],
            'exclusion_terms' => ['Fast food', 'Coupons'],
            'in_market' => ['Dining & Nightlife', 'Food & Beverage Events'],
            'affinity' => ['Foodies', 'Wine Enthusiasts', 'Nightlife Enthusiasts'],
            'review_positive' => ['the wine selection is curated with care', 'the staff explains every glass without being pretentious', 'the small plates are great for sharing', 'a relaxed atmosphere for an evening with friends'],
            'review_negative' => ['it is hard to get a table on Friday and Saturday', 'prices per glass are on the high side', 'it gets loud when the bar is full'],
            'motivations' => ['Discover new wines without committing to a full bottle', 'Relaxed evening out with friends or a date', 'Book a private tasting for a team or birthday'],
            'pain_points' => ['Wine lists in restaurants feel intimidating', 'No table available at short notice on weekends'],
            'channels' => ['Instagram', 'Google Maps', 'Word of mouth', 'Local city magazines'],
        ],
        'industrial' => [
            'interest_terms' => ['Logistics', 'Supply chain management', 'Industrial engineering', 'Warehouse automation', 'Lean manufacturing', 'Förderanlagen-Planer'],
            'behavior_terms' => ['Small business owners', 'Facebook page admins'],
            'exclusion_terms' => ['Job hunting', 'Students'],
            'in_market' => ['Industrial Equipment', 'Logistics Services', 'Business Technology'],
            'affinity' => ['Business Professionals', 'Technophiles'],
            'review_positive' => ['commissioning was on schedule', 'service technicians respond quickly', 'the planning team understood our warehouse layout'],
            'review_negative' => ['spare parts can take weeks', 'the initial quote was hard to compare', 'documentation only in German'],
            'motivations' => ['Reduce manual handling and picking errors', 'Scale throughput without a new building', 'Plan a retrofit during ongoing operations'],
            'pain_points' => ['Downtime during conversion is expensive', 'Hard to compare offers of system integrators', 'Lack of skilled staff in the warehouse'],
            'channels' => ['LinkedIn', 'Trade fairs (LogiMAT)', 'Trade press', 'Google Search'],
        ],
        'care' => [
            'interest_terms' => ['Nursing', 'Registered nurse', 'Elderly care', 'Caregiver', "Alzheimer's disease", 'Pflegekräfte-Netzwerk'],
            'behavior_terms' => ['Commuters'],
            'exclusion_terms' => ['Students'],
            'in_market' => ['Jobs & Education', 'Healthcare Jobs'],
            'affinity' => ['Healthcare Professionals'],
            'review_positive' => ['the team is supportive and schedules are reliable', 'management listens to the nursing staff', 'patients and families feel well looked after'],
            'review_negative' => ['weekend shifts are frequent', 'the paperwork takes too much time', 'parking near the office is difficult'],
            'motivations' => ['Reliable shift plans that fit family life', 'More time per patient than in a hospital', 'Fair pay and a company car for tours'],
            'pain_points' => ['Burnout in understaffed teams', 'Unplanned calls on days off', 'Long commutes between patients'],
            'channels' => ['Facebook', 'Instagram', 'Indeed', 'Referrals by colleagues'],
        ],
        'software' => [
            'interest_terms' => ['Software as a service', 'Cloud computing', 'Project management', 'Entrepreneurship', 'Productivity software', 'SaaS-Entscheider'],
            'behavior_terms' => ['Small business owners', 'Technology early adopters'],
            'exclusion_terms' => ['Students', 'Online games'],
            'in_market' => ['Business Software', 'Collaboration Software'],
            'affinity' => ['Technophiles', 'Business Professionals'],
            'review_positive' => ['onboarding took less than a day', 'support answers within hours', 'integrations work out of the box'],
            'review_negative' => ['pricing jumps between plans', 'the mobile app lacks features', 'reporting is limited'],
            'motivations' => ['Replace spreadsheets with one shared tool', 'Get visibility for management', 'Keep data hosted in the EU'],
            'pain_points' => ['Too many disconnected tools', 'Fear of a long rollout', 'GDPR concerns with US vendors'],
            'channels' => ['LinkedIn', 'Google Search', 'Software review portals', 'Newsletters'],
        ],
        'nonprofit' => [
            'interest_terms' => ['Volunteering', 'Charity and causes', 'Environmentalism', 'Community issues', 'Spenden-Community'],
            'behavior_terms' => ['Engaged shoppers'],
            'exclusion_terms' => ['Coupons'],
            'in_market' => ['Charitable Giving'],
            'affinity' => ['Green Living Enthusiasts', 'Social Causes'],
            'review_positive' => ['transparent reports on where money goes', 'volunteers are well organized'],
            'review_negative' => ['too many donation letters', 'hard to cancel a membership online'],
            'motivations' => ['Make a visible local difference', 'Support a cause with a regular small amount'],
            'pain_points' => ['Distrust in how donations are used', 'Feeling of too many appeals'],
            'channels' => ['Facebook', 'Instagram', 'Local press', 'Events'],
        ],
        'education' => [
            'interest_terms' => ['Online learning', 'Professional development', 'Higher education', 'Career development', 'Weiterbildungs-Fans'],
            'behavior_terms' => ['Technology early adopters'],
            'exclusion_terms' => ['Online games'],
            'in_market' => ['Education', 'Continuing Education'],
            'affinity' => ['Lifelong Learners'],
            'review_positive' => ['trainers know the practice', 'flexible evening classes'],
            'review_negative' => ['certificates are not widely recognized', 'course materials are outdated'],
            'motivations' => ['Get a promotion or a better job', 'Learn next to a full-time job'],
            'pain_points' => ['Little time next to work and family', 'Unclear value of certificates'],
            'channels' => ['Google Search', 'LinkedIn', 'Instagram', 'Employer recommendations'],
        ],
        'retail' => [
            'interest_terms' => ['Online shopping', 'Fashion', 'Shoes', 'Interior design', 'Sustainable fashion', 'Boutique-Liebhaber'],
            'behavior_terms' => ['Engaged shoppers'],
            'exclusion_terms' => ['Coupons', 'Discount stores'],
            'in_market' => ['Apparel & Accessories', 'Home Furnishings'],
            'affinity' => ['Fashionistas', 'Shoppers'],
            'review_positive' => ['friendly advice in the shop', 'good selection of local brands'],
            'review_negative' => ['limited sizes in stock', 'returns take long'],
            'motivations' => ['Find unique pieces not sold everywhere', 'Get honest advice in person'],
            'pain_points' => ['Online sizes rarely fit', 'Fast fashion feels disposable'],
            'channels' => ['Instagram', 'Pinterest', 'Google Maps', 'Newsletter'],
        ],
        'fitness' => [
            'interest_terms' => ['Physical fitness', 'Yoga', 'Personal trainer', 'Healthy diet', 'Diabetes mellitus', 'Studio-Neulinge'],
            'behavior_terms' => ['Engaged shoppers'],
            'exclusion_terms' => ['Fast food'],
            'in_market' => ['Fitness Services'],
            'affinity' => ['Health & Fitness Buffs'],
            'review_positive' => ['trainers correct technique patiently', 'clean changing rooms'],
            'review_negative' => ['crowded in the evening', 'contract cancellation is complicated'],
            'motivations' => ['Get back into a routine', 'Train with guidance instead of alone'],
            'pain_points' => ['Long contract terms', 'Intimidating gym atmosphere'],
            'channels' => ['Instagram', 'Google Maps', 'Friends'],
        ],
        'general' => [
            'interest_terms' => ['Online shopping', 'Small business', 'Local events', 'Family', 'Lokale-Entdecker'],
            'behavior_terms' => ['Engaged shoppers'],
            'exclusion_terms' => ['Coupons'],
            'in_market' => ['Business Services'],
            'affinity' => ['Shoppers'],
            'review_positive' => ['friendly and competent team', 'fast and reliable service'],
            'review_negative' => ['hard to reach by phone', 'prices are not transparent'],
            'motivations' => ['Save time with a reliable provider', 'Get personal advice'],
            'pain_points' => ['Unclear prices', 'Slow responses'],
            'channels' => ['Google Search', 'Facebook', 'Word of mouth'],
        ],
    ];

    /**
     * Fake Meta targeting options: [id, name, type, path, audience lower bound].
     *
     * @var list<array{0: string, 1: string, 2: 'interests'|'behaviors', 3: list<string>, 4: int}>
     */
    public const META_OPTIONS = [
        ['990100000001', 'Wine', 'interests', ['Interests', 'Food and drink', 'Alcoholic beverages'], 210_000_000],
        ['990100000002', 'Wine tasting', 'interests', ['Interests', 'Food and drink', 'Alcoholic beverages'], 18_000_000],
        ['990100000003', 'Fine dining', 'interests', ['Interests', 'Food and drink', 'Restaurants'], 34_000_000],
        ['990100000004', 'Gourmet (food & drink)', 'interests', ['Interests', 'Food and drink', 'Cuisine'], 41_000_000],
        ['990100000005', 'Restaurants', 'interests', ['Interests', 'Food and drink'], 380_000_000],
        ['990100000006', 'Bars (drinking establishments)', 'interests', ['Interests', 'Food and drink'], 120_000_000],
        ['990100000007', 'Fast food', 'interests', ['Interests', 'Food and drink', 'Restaurants'], 260_000_000],
        ['990100000008', 'Coupons', 'interests', ['Interests', 'Shopping and fashion', 'Shopping'], 95_000_000],
        ['990100000009', 'Coffee', 'interests', ['Interests', 'Food and drink', 'Beverages'], 330_000_000],
        ['990100000010', 'Logistics', 'interests', ['Interests', 'Business and industry'], 44_000_000],
        ['990100000011', 'Supply chain management', 'interests', ['Interests', 'Business and industry'], 21_000_000],
        ['990100000012', 'Industrial engineering', 'interests', ['Interests', 'Business and industry', 'Engineering'], 12_000_000],
        ['990100000013', 'Warehouse', 'interests', ['Interests', 'Business and industry'], 9_500_000],
        ['990100000014', 'Lean manufacturing', 'interests', ['Interests', 'Business and industry', 'Manufacturing'], 3_100_000],
        ['990100000015', 'Manufacturing', 'interests', ['Interests', 'Business and industry'], 58_000_000],
        ['990100000016', 'Nursing', 'interests', ['Interests', 'Business and industry', 'Health care'], 61_000_000],
        ['990100000017', 'Registered nurse', 'interests', ['Interests', 'Business and industry', 'Health care'], 22_000_000],
        ['990100000018', 'Elderly care', 'interests', ['Interests', 'Family and relationships'], 14_000_000],
        ['990100000019', 'Caregiver', 'interests', ['Interests', 'Family and relationships'], 19_000_000],
        ['990100000020', "Alzheimer's disease", 'interests', ['Interests', 'Health'], 16_000_000],
        ['990100000021', 'Diabetes mellitus', 'interests', ['Interests', 'Health'], 30_000_000],
        ['990100000022', 'Software as a service', 'interests', ['Interests', 'Technology', 'Software'], 15_000_000],
        ['990100000023', 'Cloud computing', 'interests', ['Interests', 'Technology'], 47_000_000],
        ['990100000024', 'Project management', 'interests', ['Interests', 'Business and industry'], 39_000_000],
        ['990100000025', 'Entrepreneurship', 'interests', ['Interests', 'Business and industry'], 170_000_000],
        ['990100000026', 'Productivity software', 'interests', ['Interests', 'Technology', 'Software'], 8_200_000],
        ['990100000027', 'Volunteering', 'interests', ['Interests', 'Hobbies and activities'], 95_000_000],
        ['990100000028', 'Charity and causes', 'interests', ['Interests', 'Hobbies and activities'], 210_000_000],
        ['990100000029', 'Environmentalism', 'interests', ['Interests', 'Hobbies and activities'], 88_000_000],
        ['990100000030', 'Community issues', 'interests', ['Interests', 'Hobbies and activities'], 140_000_000],
        ['990100000031', 'Online learning', 'interests', ['Interests', 'Education'], 64_000_000],
        ['990100000032', 'Professional development', 'interests', ['Interests', 'Education'], 52_000_000],
        ['990100000033', 'Higher education', 'interests', ['Interests', 'Education'], 230_000_000],
        ['990100000034', 'Career development', 'interests', ['Interests', 'Education'], 48_000_000],
        ['990100000035', 'Online shopping', 'interests', ['Interests', 'Shopping and fashion'], 900_000_000],
        ['990100000036', 'Fashion', 'interests', ['Interests', 'Shopping and fashion'], 700_000_000],
        ['990100000037', 'Shoes', 'interests', ['Interests', 'Shopping and fashion'], 420_000_000],
        ['990100000038', 'Interior design', 'interests', ['Interests', 'Hobbies and activities', 'Home and garden'], 310_000_000],
        ['990100000039', 'Sustainable fashion', 'interests', ['Interests', 'Shopping and fashion'], 11_000_000],
        ['990100000040', 'Discount stores', 'interests', ['Interests', 'Shopping and fashion', 'Shopping'], 230_000_000],
        ['990100000041', 'Physical fitness', 'interests', ['Interests', 'Fitness and wellness'], 600_000_000],
        ['990100000042', 'Yoga', 'interests', ['Interests', 'Fitness and wellness'], 280_000_000],
        ['990100000043', 'Personal trainer', 'interests', ['Interests', 'Fitness and wellness'], 45_000_000],
        ['990100000044', 'Healthy diet', 'interests', ['Interests', 'Fitness and wellness'], 210_000_000],
        ['990100000045', 'Small business', 'interests', ['Interests', 'Business and industry'], 190_000_000],
        ['990100000046', 'Local events', 'interests', ['Interests', 'Entertainment', 'Events'], 75_000_000],
        ['990100000047', 'Family', 'interests', ['Interests', 'Family and relationships'], 1_200_000_000],
        ['990100000048', 'Job hunting', 'interests', ['Interests', 'Business and industry', 'Employment'], 90_000_000],
        ['990100000049', 'Online games', 'interests', ['Interests', 'Entertainment', 'Games'], 800_000_000],
        ['990100000050', 'Christianity', 'interests', ['Interests', 'Religion'], 600_000_000],
        ['990100000051', 'Politics', 'interests', ['Interests', 'Politics and social issues'], 420_000_000],
        ['990200000001', 'Frequent travelers', 'behaviors', ['Behaviors', 'Travel'], 280_000_000],
        ['990200000002', 'Engaged shoppers', 'behaviors', ['Behaviors', 'Purchase behavior'], 780_000_000],
        ['990200000003', 'Small business owners', 'behaviors', ['Behaviors', 'Digital activities'], 150_000_000],
        ['990200000004', 'Facebook page admins', 'behaviors', ['Behaviors', 'Digital activities'], 210_000_000],
        ['990200000005', 'Technology early adopters', 'behaviors', ['Behaviors', 'Digital activities'], 220_000_000],
        ['990200000006', 'Commuters', 'behaviors', ['Behaviors', 'Travel'], 120_000_000],
        ['990200000007', 'Students', 'behaviors', ['Demographics', 'Education'], 300_000_000],
    ];

    /**
     * Approximate population per country used for fake reach estimates.
     *
     * @var array<string, int>
     */
    public const POPULATION = [
        'DE' => 84_000_000, 'AT' => 9_100_000, 'CH' => 8_900_000, 'LI' => 40_000, 'LU' => 670_000,
        'NL' => 17_900_000, 'BE' => 11_800_000, 'FR' => 68_000_000, 'IT' => 59_000_000, 'ES' => 48_000_000,
        'PL' => 37_000_000, 'GB' => 68_000_000, 'US' => 335_000_000,
    ];

    public static function detectTopic(string $text): string
    {
        $text = mb_strtolower($text);
        $best = 'general';
        $bestScore = 0;
        foreach (self::TOPIC_KEYWORDS as $topic => $keywords) {
            $score = 0;
            foreach ($keywords as $keyword) {
                $score += substr_count($text, $keyword);
            }
            if ($score > $bestScore) {
                $best = $topic;
                $bestScore = $score;
            }
        }

        return $best;
    }

    /**
     * @return array{interest_terms: list<string>, behavior_terms: list<string>, exclusion_terms: list<string>, in_market: list<string>, affinity: list<string>, review_positive: list<string>, review_negative: list<string>, motivations: list<string>, pain_points: list<string>, channels: list<string>}
     */
    public static function topic(string $topic): array
    {
        return self::TOPICS[$topic] ?? self::TOPICS['general'];
    }

    /**
     * Stable pseudo-random integer in [min, max] derived from a seed string.
     */
    public static function number(string $seed, int $min, int $max): int
    {
        if ($max <= $min) {
            return $min;
        }

        return $min + (crc32($seed) % ($max - $min + 1));
    }
}
