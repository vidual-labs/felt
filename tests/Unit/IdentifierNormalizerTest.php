<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Audiences\IdentifierNormalizer;
use PHPUnit\Framework\TestCase;

final class IdentifierNormalizerTest extends TestCase
{
    public function test_emails_are_trimmed_and_lower_cased(): void
    {
        $this->assertSame('max.mustermann@example.de', IdentifierNormalizer::email('  Max.Mustermann@Example.DE '));
        $this->assertNull(IdentifierNormalizer::email('ja'));
        $this->assertNull(IdentifierNormalizer::email(''));
        // Known SHA-256 of the normalised address, as the platforms compute it.
        $this->assertSame('973dfe463ec85785f5f95af5ba3906eedb2d931c24e69824a89ea65dba4e813b', IdentifierNormalizer::hash((string) IdentifierNormalizer::email('Test@Example.com')));
    }

    public function test_google_drops_the_dots_of_gmail_addresses_only(): void
    {
        $this->assertSame('maxmustermann@gmail.com', IdentifierNormalizer::googleEmail('max.mustermann@gmail.com'));
        $this->assertSame('maxmustermann@googlemail.com', IdentifierNormalizer::googleEmail('max.muster.mann@googlemail.com'));
        $this->assertSame('max.mustermann@web.de', IdentifierNormalizer::googleEmail('max.mustermann@web.de'));
    }

    public function test_names_lose_titles_punctuation_and_spaces_but_keep_accents(): void
    {
        $this->assertSame('jürgen', IdentifierNormalizer::name(' Jürgen '));
        $this->assertSame('müllerlüdenscheidt', IdentifierNormalizer::name('Müller-Lüdenscheidt'));
        $this->assertSame('erika', IdentifierNormalizer::name('Dr. Erika'));
        $this->assertNull(IdentifierNormalizer::name('Herr'));
        $this->assertSame(['max', 'mustermann'], IdentifierNormalizer::splitName('Max Mustermann'));
        $this->assertSame(['erika', 'mustermann'], IdentifierNormalizer::splitName('Mustermann, Erika'));
        $this->assertSame(['erika', 'mustermann'], IdentifierNormalizer::splitName('Frau Dr. Erika Mustermann'));
        $this->assertSame([null, null], IdentifierNormalizer::splitName('Mustermann'));
    }

    public function test_postal_codes_and_countries(): void
    {
        $this->assertSame('10115', IdentifierNormalizer::postalCode(' 10115 '));
        $this->assertSame('1010', IdentifierNormalizer::postalCode('A-1010'));
        $this->assertSame('8001', IdentifierNormalizer::postalCode('CH - 8001'));
        $this->assertSame('sw1a1aa', IdentifierNormalizer::postalCode('SW1A 1AA'));
        $this->assertNull(IdentifierNormalizer::postalCode('-'));

        $this->assertSame('DE', IdentifierNormalizer::country('Deutschland'));
        $this->assertSame('AT', IdentifierNormalizer::country(' österreich'));
        $this->assertSame('CH', IdentifierNormalizer::country('Schweiz'));
        $this->assertSame('CH', IdentifierNormalizer::country('ch'));
        $this->assertNull(IdentifierNormalizer::country('Atlantis'));
    }
}
