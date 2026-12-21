<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Customers\CustomerImporter;
use App\Livewire\Projects\Show;
use App\Models\CustomerImport;
use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\CustomerCsv;
use Tests\TestCase;
use ZipArchive;

final class CustomerListExportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(CustomerImport::DISK);
        $this->actingAs(User::factory()->create());
    }

    private function importReady(Project $project): CustomerImport
    {
        $importer = app(CustomerImporter::class);
        $import = $importer->upload($project, UploadedFile::fake()->createWithContent('kunden.csv', CustomerCsv::make(150)));
        $mapping = [];
        foreach ($import->columns ?? [] as $column) {
            $mapping[$column['index']] = $column['suggested'];
        }
        $importer->confirm($import, $mapping);

        return $import->refresh();
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return TestResponse<Response>
     */
    private function export(Project $project, string $csv, array $extra = ['legal_basis' => '1']): TestResponse
    {
        return $this->post(route('projects.customer-lists', $project), [
            'customer_file' => UploadedFile::fake()->createWithContent('kunden.csv', $csv),
        ] + $extra);
    }

    /**
     * Reads the ZIP of a download response and lets the response delete it, as sending it would.
     *
     * @param  TestResponse<Response>  $response
     * @return array<string, string>
     */
    private function files(TestResponse $response): array
    {
        $base = $response->baseResponse;
        $this->assertInstanceOf(BinaryFileResponse::class, $base);
        $path = $base->getFile()->getPathname();

        $zip = new ZipArchive;
        $this->assertTrue($zip->open($path));
        $files = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = (string) $zip->getNameIndex($i);
            $files[$name] = (string) $zip->getFromName($name);
        }
        $zip->close();

        ob_start();
        $base->sendContent();
        ob_end_clean();
        $this->assertFileDoesNotExist($path);

        return $files;
    }

    /** @return list<list<string>> */
    private static function rows(string $csv): array
    {
        $lines = array_values(array_filter(explode("\n", $csv)));

        return array_map(static fn (string $l): array => explode(',', $l), array_slice($lines, 1));
    }

    public function test_hashed_lists_are_built_per_platform_and_segment_without_keeping_anything(): void
    {
        $project = Project::factory()->create();
        $import = $this->importReady($project);
        $segments = $import->segmentList();
        $this->assertCount(2, $segments);
        $this->assertNotNull($import->assignmentModel());

        $response = $this->export($project, CustomerCsv::make(150));
        $response->assertOk()->assertHeader('Content-Type', 'application/zip');
        $files = $this->files($response);

        $this->assertSame(
            [
                'meta/all-customers.csv', 'google/all-customers.csv', 'tiktok/all-customers.csv',
                'meta/segment-a.csv', 'google/segment-a.csv', 'tiktok/segment-a.csv',
                'meta/segment-b.csv', 'google/segment-b.csv', 'tiktok/segment-b.csv', 'README.txt',
            ],
            array_keys($files),
        );

        // No plaintext identifier anywhere.
        foreach ($files as $name => $contents) {
            foreach ([CustomerCsv::SECRET_EMAIL_DOMAIN, 'vorname1', 'nachname1', 'Vorname1', 'Nachname1'] as $plain) {
                $this->assertStringNotContainsString($plain, $contents, $name);
            }
        }

        // Meta: every column hashed, as normalised by the platform rules.
        $meta = self::rows($files['meta/all-customers.csv']);
        $this->assertSame('email,fn,ln,zip,country', strtok($files['meta/all-customers.csv'], "\n"));
        $this->assertCount(150, $meta);
        $this->assertSame([
            hash('sha256', 'person0@'.CustomerCsv::SECRET_EMAIL_DOMAIN),
            hash('sha256', 'vorname'),
            hash('sha256', 'nachname'),
            hash('sha256', '10100'),
            hash('sha256', 'de'),
        ], $meta[0]);

        // Google: e-mail and names hashed, country and postal code in plain text.
        $google = self::rows($files['google/all-customers.csv']);
        $this->assertSame('Email,First Name,Last Name,Country,Zip', strtok($files['google/all-customers.csv'], "\n"));
        $this->assertSame([hash('sha256', 'person0@'.CustomerCsv::SECRET_EMAIL_DOMAIN), hash('sha256', 'vorname'), hash('sha256', 'nachname'), 'DE', '10100'], $google[0]);

        // TikTok (consumer project): hashed e-mail only, under TikTok's column name.
        $this->assertSame("Email_SHA256\n".hash('sha256', 'person0@'.CustomerCsv::SECRET_EMAIL_DOMAIN), implode("\n", array_slice(explode("\n", $files['tiktok/all-customers.csv']), 0, 2)));
        $this->assertStringContainsString('TikTok (Ads Manager', $files['README.txt']);
        $this->assertStringContainsString('below the TikTok minimum of 1000', $files['README.txt']);

        // Every customer lands in the segment that the import put them in.
        $this->assertCount($segments[0]['size'], self::rows($files['meta/segment-a.csv']));
        $this->assertCount($segments[1]['size'], self::rows($files['meta/segment-b.csv']));

        $this->assertStringContainsString('felt does not keep a copy', $files['README.txt']);
        $this->assertStringContainsString('No country column: country DE', $files['README.txt']);

        // Nothing stored: no file on the disk, the import unchanged.
        $this->assertSame([], Storage::disk(CustomerImport::DISK)->allFiles());
        $this->assertSame($segments, $import->refresh()->segmentList());
    }

    public function test_business_projects_get_a_linkedin_list_with_hashed_emails_only(): void
    {
        $project = Project::factory()->b2bComplex()->create();
        $this->importReady($project);

        $files = $this->files($this->export($project, CustomerCsv::make(150))->assertOk());
        $this->assertArrayNotHasKey('tiktok/all-customers.csv', $files);

        $this->assertSame("email\n".hash('sha256', 'person0@'.CustomerCsv::SECRET_EMAIL_DOMAIN), implode("\n", array_slice(explode("\n", $files['linkedin/all-customers.csv']), 0, 2)));

        // The B2B factory project covers several countries and the file has none: e-mail only, and the README says so.
        $this->assertSame([hash('sha256', 'person0@'.CustomerCsv::SECRET_EMAIL_DOMAIN), '', '', '', ''], self::rows($files['meta/all-customers.csv'])[0]);
        $this->assertStringContainsString('names and postal codes were not used', $files['README.txt']);
    }

    public function test_the_legal_basis_must_be_confirmed(): void
    {
        $project = Project::factory()->create();
        $this->importReady($project);

        $this->export($project, CustomerCsv::make(150), [])
            ->assertRedirect()
            ->assertSessionHasErrorsIn('audiences', ['legal_basis']);
    }

    public function test_a_file_without_identifiers_or_customer_data_is_refused(): void
    {
        $project = Project::factory()->create();
        $this->export($project, CustomerCsv::make(150))
            ->assertSessionHasErrorsIn('audiences', ['customer_file' => 'Import the customer data first; the lists follow its segments.']);

        $this->importReady($project);
        $this->export($project, "Alter;Umsatz\n".str_repeat("40;100\n", 30))
            ->assertSessionHasErrorsIn('audiences', ['customer_file']);
    }

    public function test_a_file_without_the_segment_columns_gets_only_the_full_list(): void
    {
        $project = Project::factory()->create();
        $this->importReady($project);
        $csv = "E-Mail;Land\n";
        for ($i = 0; $i < 30; $i++) {
            $csv .= " Person.{$i}@Example.COM ;Österreich\n";
        }
        $csv .= "Person.0@example.com;AT\n"; // duplicate

        $files = $this->files($this->export($project, $csv)->assertOk());

        $this->assertSame(['meta/all-customers.csv', 'google/all-customers.csv', 'tiktok/all-customers.csv', 'README.txt'], array_keys($files));
        $meta = self::rows($files['meta/all-customers.csv']);
        $this->assertCount(30, $meta);
        $this->assertSame([hash('sha256', 'person.0@example.com'), '', '', '', ''], $meta[0]);
        $this->assertStringContainsString('the file lacks the column(s)', $files['README.txt']);
    }

    public function test_imports_from_before_the_segment_model_get_only_the_full_list(): void
    {
        $project = Project::factory()->create();
        $import = $this->importReady($project);
        $import->update(['segment_model' => null]);

        $files = $this->files($this->export($project, CustomerCsv::make(150))->assertOk());

        $this->assertSame(['meta/all-customers.csv', 'google/all-customers.csv', 'tiktok/all-customers.csv', 'README.txt'], array_keys($files));
        $this->assertStringContainsString('Upload it again under Customers', $files['README.txt']);
        Livewire::test(Show::class, ['project' => $project, 'tab' => 'customers'])
            ->assertSee('upload it again above to get one list per segment');
    }

    public function test_the_customers_tab_offers_the_lists(): void
    {
        $project = Project::factory()->create();
        $this->importReady($project);
        Livewire::test(Show::class, ['project' => $project, 'tab' => 'customers'])
            ->assertSee('Hashed customer lists')
            ->assertSee('All customers');
    }
}
