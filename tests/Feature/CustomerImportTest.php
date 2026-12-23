<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Customers\CustomerImporter;
use App\Customers\CustomerImportException;
use App\Enums\CustomerImportStatus;
use App\Enums\DataClassification;
use App\Enums\PersonaType;
use App\Enums\ProjectStatus;
use App\Enums\SignalKind;
use App\Enums\WarningCode;
use App\Livewire\Projects\Show;
use App\Llm\Clients\FakeLlm;
use App\Llm\LlmRouter;
use App\Models\CustomerImport;
use App\Models\Project;
use App\Models\User;
use App\Projects\ProjectRunner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Support\CustomerCsv;
use Tests\Support\SpyLlm;
use Tests\TestCase;

final class CustomerImportTest extends TestCase
{
    use RefreshDatabase;

    /** Values of identifier and sensitive columns: none of them may be stored or sent anywhere. */
    private const PERSONAL = [CustomerCsv::SECRET_EMAIL_DOMAIN, 'Vorname1', 'Nachname1', 'Musterstraße', '+49 89', 'K10001', 'katholisch', 'evangelisch'];

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(CustomerImport::DISK);
    }

    private function upload(Project $project, int $rows = 150): CustomerImport
    {
        return app(CustomerImporter::class)->upload($project, UploadedFile::fake()->createWithContent('kunden.csv', CustomerCsv::make($rows)));
    }

    /** @return array<int, string> */
    private function suggested(CustomerImport $import): array
    {
        $mapping = [];
        foreach ($import->columns ?? [] as $column) {
            $mapping[$column['index']] = $column['suggested'];
        }

        return $mapping;
    }

    private function importReady(Project $project): CustomerImport
    {
        $import = $this->upload($project);
        app(CustomerImporter::class)->confirm($import, $this->suggested($import));

        return $import->refresh();
    }

    /** @return array<string, mixed> */
    private function spec(Project $project): array
    {
        $spec = $project->latestSpec;
        $this->assertNotNull($spec);

        return $spec->spec;
    }

    /**
     * @param  array<string, mixed>  $spec
     * @return Collection<int, array<string, mixed>>
     */
    private function specPersonas(array $spec): Collection
    {
        /** @var list<array<string, mixed>> $personas */
        $personas = $spec['personas'];

        return collect($personas);
    }

    /**
     * @param  array<string, mixed>  $spec
     * @return Collection<int, array<string, mixed>>
     */
    private function customerLists(array $spec): Collection
    {
        /** @var array{lists: list<array<string, mixed>>} $audiences */
        $audiences = $spec['custom_audiences'];

        return collect($audiences['lists']);
    }

    public function test_the_upload_is_kept_only_encrypted_until_the_columns_are_confirmed(): void
    {
        $import = $this->upload(Project::factory()->create());

        $this->assertSame(CustomerImportStatus::AwaitingMapping, $import->status);
        $this->assertSame(150, $import->row_count);
        $this->assertNotNull($import->raw_path);
        $stored = (string) Storage::disk(CustomerImport::DISK)->get($import->raw_path);
        foreach (self::PERSONAL as $value) {
            $this->assertStringNotContainsString($value, $stored);
        }
        $this->assertStringNotContainsString('München', (string) DB::table('customer_imports')->value('columns'), 'column previews are encrypted');
    }

    public function test_aggregation_keeps_no_personal_values_and_deletes_the_file(): void
    {
        $import = $this->importReady(Project::factory()->create());

        $this->assertSame(CustomerImportStatus::Ready, $import->status, (string) $import->error);
        $this->assertNull($import->raw_path);
        $this->assertSame([], Storage::disk(CustomerImport::DISK)->allFiles());
        $this->assertGreaterThanOrEqual(2, count($import->segmentList()));

        $everything = json_encode([$import->columns, $import->mapping, $import->aggregates, $import->segments, DB::table('customer_imports')->get()]);
        foreach (self::PERSONAL as $value) {
            $this->assertStringNotContainsString($value, (string) $everything, $value);
        }
    }

    public function test_locked_and_duplicate_columns_cannot_be_mapped(): void
    {
        $import = $this->upload(Project::factory()->create());
        $index = array_column($import->columns ?? [], 'index', 'header');

        try {
            app(CustomerImporter::class)->confirm($import, [$index['E-Mail'] => 'city', $index['Konfession'] => 'industry']);
            $this->fail('Only locked columns were mapped; nothing may be read.');
        } catch (CustomerImportException $e) {
            $this->assertStringContainsString('at least one column', $e->getMessage());
        }

        $this->expectException(CustomerImportException::class);
        app(CustomerImporter::class)->confirm($import, [$index['Ort'] => 'city', $index['PLZ'] => 'city']);
    }

    public function test_a_failed_aggregation_still_deletes_the_file(): void
    {
        $import = $this->upload(Project::factory()->create());
        $index = array_column($import->columns ?? [], 'index', 'header');

        app(CustomerImporter::class)->confirm($import, [$index['Ort'] => 'revenue']); // no numbers in that column

        $import->refresh();
        $this->assertSame(CustomerImportStatus::Failed, $import->status);
        $this->assertStringContainsString('enough values', (string) $import->error);
        $this->assertSame([], Storage::disk(CustomerImport::DISK)->allFiles());
    }

    public function test_files_too_small_to_stay_anonymous_are_refused(): void
    {
        $this->expectException(CustomerImportException::class);
        $this->expectExceptionMessage('At least 20');
        $this->upload(Project::factory()->create(), 12);
    }

    public function test_customer_data_refines_personas_on_the_local_model_only_and_feeds_the_spec(): void
    {
        $cloud = new SpyLlm(new FakeLlm(cloud: true));
        $local = new SpyLlm(new FakeLlm(cloud: false));
        $this->app->instance(LlmRouter::class, new LlmRouter($cloud, $local));
        $this->actingAs(User::factory()->create());
        $project = Project::factory()->create();
        $import = $this->importReady($project);

        Livewire::test(Show::class, ['project' => $project])->call('runAll');
        $this->assertSame(ProjectStatus::Ready, $project->refresh()->status, (string) $project->last_error);

        // Never in a cloud request; the local model got the aggregates.
        foreach ($cloud->requests as $request) {
            $haystack = $request->system.$request->prompt.json_encode($request->context);
            $this->assertStringNotContainsString('customer data', $haystack, $request->purpose);
            $this->assertStringNotContainsString('Segment A', $haystack, $request->purpose);
        }
        $refinement = collect($local->requests)->firstWhere('purpose', 'persona_refinement');
        $this->assertNotNull($refinement);
        $this->assertStringContainsString('150 customers', $refinement->prompt);
        foreach (self::PERSONAL as $value) {
            $this->assertStringNotContainsString($value, $refinement->prompt);
        }

        // A confidential customer-data signal backs the new attributes.
        $signal = $project->signals()->where('kind', SignalKind::CustomerData)->sole();
        $this->assertSame(DataClassification::ClientConfidential, $signal->classification);
        $this->assertTrue($signal->personaAttributes()->exists());

        // Segment A matched an existing persona; segment B became a persona; the negative stays last.
        $segments = $import->refresh()->segmentList();
        $this->assertSame('matched', $segments[0]['coverage']);
        $this->assertSame('new_persona', $segments[1]['coverage']);
        $personas = $project->personas()->get();
        $fromSegment = $personas->firstWhere('customer_segment', $segments[1]['index']);
        $this->assertNotNull($fromSegment);
        $this->assertSame(PersonaType::Negative, $personas->last()?->type);
        $this->assertLessThanOrEqual(6, $personas->count());

        // The spec uses the real customer count and says where customers are.
        $spec = $this->spec($project);
        $entry = $this->specPersonas($spec)->firstWhere('id', $fromSegment->public_id) ?? [];
        $this->assertSame('client_confidential', $entry['classification'] ?? null);
        $this->assertContains('customer_regions', array_column($spec['warnings'], 'code'));

        // A persona standing for a segment is seeded with that segment's list; the others with all customers.
        $segmentPersonas = array_column($segments, 'persona_id');
        $matched = $this->specPersonas($spec)->firstWhere('id', $segments[0]['persona_id']) ?? [];
        $this->assertSame($segments[0]['size'], $matched['meta']['lookalikes'][0]['estimated_seed_size'] ?? null);
        $this->assertStringContainsString('Segment A', $matched['meta']['lookalikes'][0]['seed_source'] ?? '');
        $other = $this->specPersonas($spec)->first(static fn (array $p): bool => ! $p['is_negative'] && ! in_array($p['id'], $segmentPersonas, true)) ?? [];
        $this->assertSame(150, $other['meta']['lookalikes'][0]['estimated_seed_size'] ?? null);

        // The spec lists the customer lists: all customers to exclude and seed, one per segment for its persona.
        $lists = $this->customerLists($spec);
        $this->assertSame(['all-customers', 'segment-a', 'segment-b'], $lists->pluck('id')->all());
        $all = $lists->firstWhere('id', 'all-customers') ?? [];
        $this->assertSame(150, $all['customers']);
        $this->assertSame(['exclusion', 'lookalike_seed'], array_column($all['uses'], 'use'));
        $this->assertContains($other['id'], $all['uses'][0]['persona_ids']);
        $this->assertSame(['meta/all-customers.csv', 'google/all-customers.csv', 'tiktok/all-customers.csv'], array_column($all['files'], 'file'));
        $tikTokFile = $all['files'][2];
        $this->assertSame([1000, true], [$tikTokFile['min_size'], $tikTokFile['below_minimum']]);
        $segmentB = $lists->firstWhere('id', 'segment-b') ?? [];
        $this->assertSame([['use' => 'persona_seed', 'persona_ids' => [$fromSegment->public_id]]], $segmentB['uses']);
        $this->assertSame('client_confidential', $spec['custom_audiences']['classification']);
    }

    public function test_a_segment_no_persona_covers_is_reported_in_the_spec(): void
    {
        $this->actingAs(User::factory()->create());
        $project = Project::factory()->create();
        $import = $this->importReady($project);
        app(ProjectRunner::class)->runAll($project);

        $segments = $import->refresh()->segmentList();
        $this->assertCount(2, $segments);
        $segments[1] = ['persona_id' => null, 'coverage' => 'not_covered'] + $segments[1];
        $import->update(['segments' => $segments]);
        app(ProjectRunner::class)->buildSpec($project->refresh());

        $warning = $project->refresh()->latestSpec?->warnings()->where('code', WarningCode::CustomerSegmentNotCovered)->sole();
        $this->assertStringContainsString(sprintf('Segment B (%d%% of customers', (int) round($segments[1]['share'] * 100)), (string) $warning?->message);
    }

    public function test_without_a_local_model_customer_data_is_used_as_statistics_only(): void
    {
        $cloud = new SpyLlm(new FakeLlm(cloud: true), reportsFake: false);
        $local = new SpyLlm(new FakeLlm(cloud: false));
        $this->app->instance(LlmRouter::class, new LlmRouter($cloud, $local));
        $this->actingAs(User::factory()->create());
        $project = Project::factory()->create();
        $import = $this->importReady($project);

        Livewire::test(Show::class, ['project' => $project])->call('runAll');
        $this->assertSame(ProjectStatus::Ready, $project->refresh()->status, (string) $project->last_error);

        $this->assertSame([], $local->requests);
        $this->assertFalse($project->signals()->where('kind', SignalKind::CustomerData)->exists());
        $this->assertFalse($project->personas()->whereNotNull('customer_segment')->exists());
        $this->assertNull($import->refresh()->segmentList()[0]['coverage']);

        $spec = $this->spec($project);
        $codes = array_column($spec['warnings'], 'code');
        $this->assertContains('customer_data_statistics_only', $codes);
        $this->assertContains('customer_regions', $codes);
        $this->assertSame(150, ($this->specPersonas($spec)->firstWhere('is_negative', false) ?? [])['meta']['lookalikes'][0]['estimated_seed_size'] ?? null);
    }

    public function test_removing_customer_data_removes_what_was_derived_from_it(): void
    {
        $this->actingAs(User::factory()->create());
        $project = Project::factory()->create();
        $this->importReady($project);
        Livewire::test(Show::class, ['project' => $project])->call('runAll');
        $this->assertTrue($project->personas()->whereNotNull('customer_segment')->exists());

        app(CustomerImporter::class)->remove($project);

        $this->assertNull($project->refresh()->customerImport);
        $this->assertFalse($project->personas()->whereNotNull('customer_segment')->exists());
        $this->assertFalse($project->signals()->where('kind', SignalKind::CustomerData)->exists());
        $this->assertSame(0, DB::table('persona_attributes')->where('label', 'Customer base')->count());
    }

    public function test_abandoned_uploads_and_deleted_projects_leave_no_file(): void
    {
        $project = Project::factory()->create();
        $this->upload($project);
        $this->assertCount(1, Storage::disk(CustomerImport::DISK)->allFiles());
        $project->delete();
        $this->assertSame([], Storage::disk(CustomerImport::DISK)->allFiles());

        $this->travelTo(now()->subDays(2));
        $old = $this->upload(Project::factory()->create());
        $this->travelBack();
        $this->assertSame(0, Artisan::call('felt:reap-stuck'), Artisan::output());

        $this->assertNull(CustomerImport::query()->find($old->id));
        $this->assertSame([], Storage::disk(CustomerImport::DISK)->allFiles());
    }

    public function test_the_customers_tab_uploads_confirms_shows_and_removes_customer_data(): void
    {
        $this->actingAs(User::factory()->create());
        $project = Project::factory()->create();

        $component = Livewire::test(Show::class, ['project' => $project, 'tab' => 'customers'])
            ->assertSeeHtml("Add the client's customer data")
            ->set('customerFile', UploadedFile::fake()->createWithContent('kunden.csv', CustomerCsv::make(150)))
            ->assertSet('error', null)
            ->assertSee('E-Mail')
            ->assertSee('Personal identifier · not read')
            ->assertDontSee(CustomerCsv::SECRET_EMAIL_DOMAIN);

        $import = $project->refresh()->customerImport;
        $this->assertNotNull($import);
        $this->assertSame(CustomerImportStatus::AwaitingMapping, $import->status);
        // Only the encrypted copy remains: the Livewire temporary upload is gone.
        $this->assertSame([$import->raw_path], Storage::disk(CustomerImport::DISK)->allFiles());

        $component->call('confirmCustomerColumns')
            ->assertSet('error', null)
            ->assertSee('150 customers')
            ->assertSee('Segment A')
            ->assertDontSee(CustomerCsv::SECRET_EMAIL_DOMAIN);
        $this->assertSame([], Storage::disk(CustomerImport::DISK)->allFiles());

        $component->call('runAll')->assertSet('error', null);
        $this->get(route('projects.report', $project))->assertOk()
            ->assertSee('Customer data')
            ->assertSee('Segment A')
            ->assertDontSee(CustomerCsv::SECRET_EMAIL_DOMAIN);

        $component->call('removeCustomerData')->assertSeeHtml("Add the client's customer data");
        $this->assertNull($project->refresh()->customerImport);
    }

    public function test_the_customers_tab_shows_why_a_file_was_refused(): void
    {
        $this->actingAs(User::factory()->create());
        $project = Project::factory()->create();

        Livewire::test(Show::class, ['project' => $project, 'tab' => 'customers'])
            ->set('customerFile', UploadedFile::fake()->createWithContent('kunden.csv', CustomerCsv::make(10)))
            ->assertSee('At least 20 are needed');
        $this->assertNull($project->refresh()->customerImport);
        $this->assertSame([], Storage::disk(CustomerImport::DISK)->allFiles());
    }
}
