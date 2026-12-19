<?php

declare(strict_types=1);

namespace App\Customers;

use App\Enums\CustomerField;
use App\Enums\CustomerImportStatus;
use App\Jobs\AggregateCustomerImportJob;
use App\Models\CustomerImport;
use App\Models\Project;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Upload → column check → aggregation. The file is read once to suggest a mapping, kept encrypted until
 * the operator confirms it, then aggregated in the queue and deleted. Identifier and sensitive columns are
 * never mapped, so their values are never processed.
 */
final class CustomerImporter
{
    public const MAX_BYTES = 10 * 1024 * 1024;

    public function __construct(
        private readonly ColumnDetector $detector,
        private readonly CustomerSegmenter $segmenter,
    ) {}

    /**
     * @throws CustomerImportException
     */
    public function upload(Project $project, UploadedFile $file): CustomerImport
    {
        if ($file->getSize() > self::MAX_BYTES) {
            throw new CustomerImportException('The file is larger than 10 MB. Export only the columns you need.');
        }
        $contents = (string) file_get_contents($file->getRealPath());
        $parsed = CsvReader::parse($contents);
        if (count($parsed['rows']) < CustomerAggregator::MIN_ROWS) {
            throw new CustomerImportException(sprintf('The file has %d customer rows. At least %d are needed to describe customers without describing any single one.', count($parsed['rows']), CustomerAggregator::MIN_ROWS));
        }

        $columns = $this->detector->detect($parsed['header'], $parsed['rows']);
        $path = 'customer-imports/'.Str::uuid()->toString().'.csv.enc';
        Storage::disk(CustomerImport::DISK)->put($path, Crypt::encryptString($contents));

        return DB::transaction(function () use ($project, $file, $columns, $parsed, $path): CustomerImport {
            $project->customerImport()->first()?->delete(); // one import per project; also removes its raw file
            $this->forgetDerivedData($project);

            $import = $project->customerImport()->create([
                'status' => CustomerImportStatus::AwaitingMapping,
                'filename' => Str::limit($file->getClientOriginalName(), 200, ''),
                'raw_path' => $path,
                'columns' => $columns,
                'mapping' => null,
                'row_count' => count($parsed['rows']),
            ]);
            $project->setRelation('customerImport', $import);

            return $import;
        });
    }

    /**
     * @param  array<int|string, string>  $mapping  column index => field value
     *
     * @throws CustomerImportException
     */
    public function confirm(CustomerImport $import, array $mapping): void
    {
        if ($import->status !== CustomerImportStatus::AwaitingMapping || $import->raw_path === null) {
            throw new CustomerImportException('This file has already been processed. Upload it again to change the columns.');
        }

        $clean = $this->validateMapping($import, $mapping);
        $import->update(['mapping' => $clean, 'status' => CustomerImportStatus::Processing, 'error' => null]);
        AggregateCustomerImportJob::dispatch($import->id);
    }

    /** Runs in the queue. The raw file is deleted whatever happens. */
    public function process(CustomerImport $import): void
    {
        try {
            if ($import->raw_path === null) {
                throw new CustomerImportException('The uploaded file is no longer available. Upload it again.');
            }
            $encrypted = Storage::disk(CustomerImport::DISK)->get($import->raw_path);
            if ($encrypted === null) {
                throw new CustomerImportException('The uploaded file is no longer available. Upload it again.');
            }

            $parsed = CsvReader::parse(Crypt::decryptString($encrypted));
            unset($encrypted);

            $mapping = [];
            foreach ((array) $import->mapping as $index => $field) {
                $mapping[(int) $index] = CustomerField::from((string) $field);
            }

            $records = CustomerAggregator::records($parsed['rows'], $mapping);
            unset($parsed);
            $aggregates = CustomerAggregator::aggregate($records);
            if ($aggregates['fields'] === []) {
                throw new CustomerImportException('None of the selected columns had enough values to show. Check the column assignment and upload again.');
            }
            $analysis = $this->segmenter->analyse($records);

            $import->update([
                'status' => CustomerImportStatus::Ready,
                'aggregates' => $aggregates,
                'segments' => $analysis['segments'],
                'segment_model' => $analysis['model']?->toArray(),
                'row_count' => $aggregates['rows'],
                'processed_at' => now(),
            ]);
        } catch (CustomerImportException $e) {
            $import->update(['status' => CustomerImportStatus::Failed, 'error' => $e->getMessage()]);
        } catch (Throwable $e) {
            report($e);
            $import->update(['status' => CustomerImportStatus::Failed, 'error' => 'The file could not be aggregated: '.Str::limit($e->getMessage(), 200)]);
        } finally {
            $import->deleteRawFile();
        }
    }

    /** Removes the customer data and everything derived from it. */
    public function remove(Project $project): void
    {
        DB::transaction(function () use ($project): void {
            $project->customerImport()->first()?->delete();
            $project->unsetRelation('customerImport');
            $this->forgetDerivedData($project);
        });
    }

    /**
     * Attributes and personas built from earlier customer data must not outlive it.
     */
    private function forgetDerivedData(Project $project): void
    {
        $project->personas()->whereNotNull('customer_segment')->delete();
        $signalIds = $project->signals()->where('source_url', self::signalUrl($project))->pluck('id');
        if ($signalIds->isNotEmpty()) {
            DB::table('persona_attributes')
                ->whereIn('id', DB::table('persona_attribute_signal')->whereIn('signal_id', $signalIds)->select('persona_attribute_id'))
                ->delete();
            $project->signals()->whereIn('id', $signalIds)->delete();
        }
    }

    public static function signalUrl(Project $project): string
    {
        return 'felt://projects/'.$project->public_id.'/customers';
    }

    /**
     * @param  array<int|string, string>  $mapping
     * @return array<int, string>
     *
     * @throws CustomerImportException
     */
    private function validateMapping(CustomerImport $import, array $mapping): array
    {
        $columns = [];
        foreach ($import->columns ?? [] as $column) {
            $columns[$column['index']] = $column;
        }

        $clean = [];
        $used = [];
        foreach ($mapping as $index => $value) {
            $index = (int) $index;
            $field = CustomerField::tryFrom((string) $value);
            if ($field === null || $field === CustomerField::Ignore || ! isset($columns[$index])) {
                continue;
            }
            if ($columns[$index]['locked'] !== null) {
                continue; // identifiers and sensitive columns are never read
            }
            if (isset($used[$field->value])) {
                throw new CustomerImportException(sprintf('“%s” is assigned to more than one column. Keep one and set the others to Ignore.', $field->label()));
            }
            $used[$field->value] = true;
            $clean[$index] = $field->value;
        }

        if ($clean === []) {
            throw new CustomerImportException('Assign at least one column. Nothing would be aggregated otherwise.');
        }

        return $clean;
    }
}
