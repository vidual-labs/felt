<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Audiences\HashedAudienceExporter;
use App\Customers\CustomerImportException;
use App\Models\Project;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Builds the hashed customer lists from a customer file posted with the form and returns them as one ZIP.
 * A plain form post on purpose: the file is read from PHP's own request temp file, which is gone when the
 * request ends, and never reaches Livewire's temporary upload storage. The ZIP is deleted once it is sent.
 */
final class ProjectAudienceExportController
{
    public function __invoke(Request $request, Project $project, HashedAudienceExporter $exporter): BinaryFileResponse|RedirectResponse
    {
        Gate::authorize('update', $project);

        $back = redirect()->route('projects.show', ['project' => $project, 'tab' => 'customers']);
        $request->validateWithBag('audiences', [
            'customer_file' => ['required', 'file', 'max:10240', 'mimes:csv,txt'],
            'legal_basis' => ['accepted'],
        ], [
            'customer_file.required' => 'Choose the customer CSV file.',
            'customer_file.mimes' => 'Upload a CSV file (.csv or .txt).',
            'customer_file.max' => 'The file is larger than 10 MB. Export only the columns you need.',
            'legal_basis.accepted' => 'Confirm that the client may use these customers\' contact data for advertising.',
        ]);

        /** @var UploadedFile $file */
        $file = $request->file('customer_file');
        try {
            $export = $exporter->export($project, (string) file_get_contents($file->getRealPath()));
        } catch (CustomerImportException $e) {
            return $back->withErrors(['customer_file' => $e->getMessage()], 'audiences');
        } finally {
            @unlink($file->getRealPath());
        }

        $filename = sprintf('felt-%s-customer-lists-%s.zip', Str::slug($project->client_name), now()->format('Y-m-d'));

        return response()->download($export['path'], $filename, [
            'Content-Type' => 'application/zip',
            'Cache-Control' => 'no-store',
        ])->deleteFileAfterSend();
    }
}
