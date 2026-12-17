<?php

declare(strict_types=1);

namespace App\Fakes;

/**
 * Deterministic LinkedIn targeting data for the fake connector and the fake model.
 *
 * Everything here is invented demo data. Searched entities (titles, skills, industries, locations) use ids
 * that start with "990", so they can never be mistaken for real LinkedIn URNs. Listed facets (job functions,
 * seniorities, company sizes, interface locales) mirror LinkedIn's standard values.
 */
final class FakeLinkedInCatalog
{
    /**
     * Listed facets: facet => list of [urn, name].
     *
     * @var array<string, list<array{0: string, 1: string}>>
     */
    public const LISTED = [
        'jobFunctions' => [
            ['urn:li:function:1', 'Accounting'], ['urn:li:function:2', 'Administrative'], ['urn:li:function:3', 'Arts and Design'],
            ['urn:li:function:4', 'Business Development'], ['urn:li:function:5', 'Community and Social Services'],
            ['urn:li:function:6', 'Consulting'], ['urn:li:function:7', 'Education'], ['urn:li:function:8', 'Engineering'],
            ['urn:li:function:9', 'Entrepreneurship'], ['urn:li:function:10', 'Finance'], ['urn:li:function:11', 'Healthcare Services'],
            ['urn:li:function:12', 'Human Resources'], ['urn:li:function:13', 'Information Technology'], ['urn:li:function:14', 'Legal'],
            ['urn:li:function:15', 'Marketing'], ['urn:li:function:16', 'Media and Communication'],
            ['urn:li:function:17', 'Military and Protective Services'], ['urn:li:function:18', 'Operations'],
            ['urn:li:function:19', 'Product Management'], ['urn:li:function:20', 'Program and Project Management'],
            ['urn:li:function:21', 'Purchasing'], ['urn:li:function:22', 'Quality Assurance'], ['urn:li:function:23', 'Real Estate'],
            ['urn:li:function:24', 'Research'], ['urn:li:function:25', 'Sales'], ['urn:li:function:26', 'Customer Success and Support'],
        ],
        'seniorities' => [
            ['urn:li:seniority:1', 'Unpaid'], ['urn:li:seniority:2', 'Training'], ['urn:li:seniority:3', 'Entry'],
            ['urn:li:seniority:4', 'Senior'], ['urn:li:seniority:5', 'Manager'], ['urn:li:seniority:6', 'Director'],
            ['urn:li:seniority:7', 'VP'], ['urn:li:seniority:8', 'CXO'], ['urn:li:seniority:9', 'Partner'], ['urn:li:seniority:10', 'Owner'],
        ],
        'staffCountRanges' => [
            ['urn:li:staffCountRange:(1,1)', 'Myself only'], ['urn:li:staffCountRange:(2,10)', '2-10 employees'],
            ['urn:li:staffCountRange:(11,50)', '11-50 employees'], ['urn:li:staffCountRange:(51,200)', '51-200 employees'],
            ['urn:li:staffCountRange:(201,500)', '201-500 employees'], ['urn:li:staffCountRange:(501,1000)', '501-1,000 employees'],
            ['urn:li:staffCountRange:(1001,5000)', '1,001-5,000 employees'], ['urn:li:staffCountRange:(5001,10000)', '5,001-10,000 employees'],
            ['urn:li:staffCountRange:(10001,2147483647)', '10,001+ employees'],
        ],
        'industries' => [
            ['urn:li:industry:990001', 'Logistics and Supply Chain'], ['urn:li:industry:990002', 'Machinery Manufacturing'],
            ['urn:li:industry:990003', 'Industrial Automation'], ['urn:li:industry:990004', 'Warehousing and Storage'],
            ['urn:li:industry:990005', 'Retail'], ['urn:li:industry:990006', 'Wholesale'], ['urn:li:industry:990007', 'Food and Beverage Manufacturing'],
            ['urn:li:industry:990008', 'Software Development'], ['urn:li:industry:990009', 'IT Services and IT Consulting'],
            ['urn:li:industry:990010', 'Hospitals and Health Care'], ['urn:li:industry:990011', 'Nursing Homes and Residential Care Facilities'],
            ['urn:li:industry:990012', 'Home Health Care Services'], ['urn:li:industry:990013', 'Education Administration Programs'],
            ['urn:li:industry:990014', 'Professional Training and Coaching'], ['urn:li:industry:990015', 'Non-profit Organizations'],
            ['urn:li:industry:990016', 'Restaurants'], ['urn:li:industry:990017', 'Hospitality'], ['urn:li:industry:990018', 'Automotive'],
            ['urn:li:industry:990019', 'Government Administration'], ['urn:li:industry:990020', 'Financial Services'],
            ['urn:li:industry:990021', 'Religious Institutions'], ['urn:li:industry:990022', 'Political Organizations'],
            ['urn:li:industry:990023', 'Staffing and Recruiting'], ['urn:li:industry:990024', 'Business Consulting and Services'],
            ['urn:li:industry:990025', 'Construction'], ['urn:li:industry:990026', 'Wellness and Fitness Services'],
        ],
        'interfaceLocales' => [
            ['urn:li:locale:de_DE', 'German'], ['urn:li:locale:en_US', 'English'], ['urn:li:locale:fr_FR', 'French'],
            ['urn:li:locale:it_IT', 'Italian'], ['urn:li:locale:nl_NL', 'Dutch'], ['urn:li:locale:es_ES', 'Spanish'],
        ],
    ];

    /**
     * Searched facets: facet => list of [urn, name, aliases].
     *
     * @var array<string, list<array{0: string, 1: string, 2: list<string>}>>
     */
    public const SEARCHED = [
        'titles' => [
            ['urn:li:title:990101', 'Head of Logistics', []], ['urn:li:title:990102', 'Logistics Manager', []],
            ['urn:li:title:990103', 'Warehouse Manager', []], ['urn:li:title:990104', 'Supply Chain Manager', []],
            ['urn:li:title:990105', 'Plant Manager', []], ['urn:li:title:990106', 'Operations Manager', []],
            ['urn:li:title:990107', 'Production Manager', []], ['urn:li:title:990108', 'Purchasing Manager', []],
            ['urn:li:title:990109', 'Chief Operating Officer', []], ['urn:li:title:990110', 'Managing Director', []],
            ['urn:li:title:990111', 'Registered Nurse', []], ['urn:li:title:990112', 'Nurse', []],
            ['urn:li:title:990113', 'Geriatric Nurse', []], ['urn:li:title:990114', 'Care Assistant', []],
            ['urn:li:title:990115', 'Nursing Manager', []], ['urn:li:title:990116', 'Chief Technology Officer', []],
            ['urn:li:title:990117', 'Head of IT', []], ['urn:li:title:990118', 'Product Manager', []],
            ['urn:li:title:990119', 'Software Engineer', []], ['urn:li:title:990120', 'Head of Marketing', []],
            ['urn:li:title:990121', 'Marketing Manager', []], ['urn:li:title:990122', 'Human Resources Manager', []],
            ['urn:li:title:990123', 'Training Manager', []], ['urn:li:title:990124', 'Learning and Development Manager', []],
            ['urn:li:title:990125', 'Store Manager', []], ['urn:li:title:990126', 'Restaurant Manager', []],
            ['urn:li:title:990127', 'Student', []], ['urn:li:title:990128', 'Intern', []],
            ['urn:li:title:990129', 'Recruiter', []], ['urn:li:title:990130', 'Owner', []],
        ],
        'skills' => [
            ['urn:li:skill:990201', 'Logistics Management', []], ['urn:li:skill:990202', 'Supply Chain Management', []],
            ['urn:li:skill:990203', 'Warehouse Management', []], ['urn:li:skill:990204', 'Lean Manufacturing', []],
            ['urn:li:skill:990205', 'Intralogistics', []], ['urn:li:skill:990206', 'Materials Handling', []],
            ['urn:li:skill:990207', 'Process Optimization', []], ['urn:li:skill:990208', 'Geriatric Care', []],
            ['urn:li:skill:990209', 'Nursing', []], ['urn:li:skill:990210', 'Patient Care', []],
            ['urn:li:skill:990211', 'Software as a Service (SaaS)', []], ['urn:li:skill:990212', 'Cloud Computing', []],
            ['urn:li:skill:990213', 'Project Management', []], ['urn:li:skill:990214', 'Digital Marketing', []],
            ['urn:li:skill:990215', 'Instructional Design', []], ['urn:li:skill:990216', 'E-Learning', []],
            ['urn:li:skill:990217', 'Retail Management', []], ['urn:li:skill:990218', 'Fundraising', []],
        ],
        'locations' => [
            ['urn:li:geo:990301', 'Germany', ['Deutschland', 'DE']], ['urn:li:geo:990302', 'Austria', ['Österreich', 'AT']],
            ['urn:li:geo:990303', 'Switzerland', ['Schweiz', 'CH']], ['urn:li:geo:990304', 'Berlin, Berlin, Germany', ['Berlin']],
            ['urn:li:geo:990305', 'Hamburg, Hamburg, Germany', ['Hamburg']], ['urn:li:geo:990306', 'Munich, Bavaria, Germany', ['München', 'Muenchen']],
            ['urn:li:geo:990307', 'Cologne, North Rhine-Westphalia, Germany', ['Köln', 'Koeln']],
            ['urn:li:geo:990308', 'Frankfurt am Main, Hesse, Germany', ['Frankfurt']], ['urn:li:geo:990309', 'Stuttgart, Baden-Württemberg, Germany', ['Stuttgart']],
            ['urn:li:geo:990310', 'Düsseldorf, North Rhine-Westphalia, Germany', ['Düsseldorf', 'Duesseldorf']],
            ['urn:li:geo:990311', 'Leipzig, Saxony, Germany', ['Leipzig']], ['urn:li:geo:990312', 'Hanover, Lower Saxony, Germany', ['Hannover']],
            ['urn:li:geo:990313', 'Nuremberg, Bavaria, Germany', ['Nürnberg', 'Nuernberg']], ['urn:li:geo:990314', 'Bremen, Bremen, Germany', ['Bremen']],
            ['urn:li:geo:990315', 'Bavaria, Germany', ['Bayern']], ['urn:li:geo:990316', 'North Rhine-Westphalia, Germany', ['Nordrhein-Westfalen', 'NRW']],
            ['urn:li:geo:990317', 'Baden-Württemberg, Germany', ['Baden-Württemberg']], ['urn:li:geo:990318', 'Lower Saxony, Germany', ['Niedersachsen']],
            ['urn:li:geo:990319', 'Vienna, Vienna, Austria', ['Wien']], ['urn:li:geo:990320', 'Graz, Styria, Austria', ['Graz']],
            ['urn:li:geo:990321', 'Linz, Upper Austria, Austria', ['Linz']], ['urn:li:geo:990322', 'Salzburg, Salzburg, Austria', ['Salzburg']],
            ['urn:li:geo:990323', 'Zurich, Zurich, Switzerland', ['Zürich']], ['urn:li:geo:990324', 'Basel, Basel, Switzerland', ['Basel']],
            ['urn:li:geo:990325', 'Bern, Bern, Switzerland', ['Bern']], ['urn:li:geo:990326', 'Geneva, Geneva, Switzerland', ['Genf', 'Genève']],
        ],
    ];

    /** Fake LinkedIn members per location (countries) or per default for smaller areas. */
    public const MEMBERS = [
        'urn:li:geo:990301' => 23_000_000, 'urn:li:geo:990302' => 2_100_000, 'urn:li:geo:990303' => 4_000_000,
        'urn:li:geo:990315' => 3_900_000, 'urn:li:geo:990316' => 5_600_000, 'urn:li:geo:990317' => 3_300_000, 'urn:li:geo:990318' => 2_100_000,
    ];

    public const CITY_MEMBERS = 900_000;

    /**
     * LinkedIn draft terms per topic for the fake model. Titles contain one near miss (replaced by validation)
     * and one invented term (dropped).
     *
     * @var array<string, array{job_titles: list<string>, skills: list<string>, industries: list<string>, job_functions: list<string>, seniorities: list<string>, company_sizes: list<string>, exclusion_titles: list<string>}>
     */
    public const TOPICS = [
        'industrial' => [
            'job_titles' => ['Head of Logistics', 'Warehouse Manager', 'Plant Manager', 'Logistics Director', 'Intralogistik-Verantwortlicher'],
            'skills' => ['Intralogistics', 'Warehouse Management', 'Lean Manufacturing'],
            'industries' => ['Logistics and Supply Chain', 'Machinery Manufacturing', 'Warehousing and Storage', 'Wholesale'],
            'job_functions' => ['Operations', 'Engineering', 'Purchasing'],
            'seniorities' => ['Manager', 'Director', 'Owner'],
            'company_sizes' => ['51-200 employees', '201-500 employees', '501-1,000 employees'],
            'exclusion_titles' => ['Student', 'Intern', 'Recruiter'],
        ],
        'software' => [
            'job_titles' => ['Chief Technology Officer', 'Head of IT', 'Product Manager', 'IT Lead', 'SaaS-Einkäufer'],
            'skills' => ['Software as a Service (SaaS)', 'Cloud Computing', 'Project Management'],
            'industries' => ['Software Development', 'IT Services and IT Consulting', 'Business Consulting and Services'],
            'job_functions' => ['Information Technology', 'Operations', 'Product Management'],
            'seniorities' => ['Manager', 'Director', 'CXO'],
            'company_sizes' => ['11-50 employees', '51-200 employees', '201-500 employees'],
            'exclusion_titles' => ['Student', 'Intern'],
        ],
        'care' => [
            'job_titles' => ['Registered Nurse', 'Geriatric Nurse', 'Care Assistant', 'Nursing Specialist', 'Pflegefachkraft-Talent'],
            'skills' => ['Geriatric Care', 'Nursing', 'Patient Care'],
            'industries' => ['Hospitals and Health Care', 'Nursing Homes and Residential Care Facilities', 'Home Health Care Services'],
            'job_functions' => ['Healthcare Services'],
            'seniorities' => ['Entry', 'Senior'],
            'company_sizes' => [],
            'exclusion_titles' => ['Recruiter'],
        ],
        'education' => [
            'job_titles' => ['Training Manager', 'Learning and Development Manager', 'Human Resources Manager', 'L&D Lead', 'Weiterbildungs-Entscheider'],
            'skills' => ['Instructional Design', 'E-Learning'],
            'industries' => ['Professional Training and Coaching', 'Education Administration Programs'],
            'job_functions' => ['Human Resources', 'Education'],
            'seniorities' => ['Manager', 'Director'],
            'company_sizes' => ['201-500 employees', '501-1,000 employees', '1,001-5,000 employees'],
            'exclusion_titles' => ['Student'],
        ],
        'general' => [
            'job_titles' => ['Managing Director', 'Operations Manager', 'Owner', 'General Manager', 'Mittelstands-Chef'],
            'skills' => ['Project Management', 'Process Optimization'],
            'industries' => ['Business Consulting and Services', 'Wholesale'],
            'job_functions' => ['Operations', 'Business Development'],
            'seniorities' => ['Manager', 'Director', 'Owner'],
            'company_sizes' => ['11-50 employees', '51-200 employees'],
            'exclusion_titles' => ['Student', 'Intern'],
        ],
    ];

    /**
     * @return array{job_titles: list<string>, skills: list<string>, industries: list<string>, job_functions: list<string>, seniorities: list<string>, company_sizes: list<string>, exclusion_titles: list<string>}
     */
    public static function topic(string $topic): array
    {
        return self::TOPICS[$topic] ?? self::TOPICS['general'];
    }
}
