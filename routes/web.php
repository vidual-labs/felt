<?php

use App\Http\Controllers\LogoutController;
use App\Http\Controllers\ProjectReportController;
use App\Http\Controllers\ProjectSpecDownloadController;
use App\Livewire\Auth\Login;
use App\Livewire\Projects\Form as ProjectForm;
use App\Livewire\Projects\Index as ProjectIndex;
use App\Livewire\Projects\Show as ProjectShow;
use App\Livewire\Settings\ApiTokens;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function (): void {
    Route::livewire('/login', Login::class)->name('login');
});

Route::middleware('auth')->group(function (): void {
    Route::redirect('/', '/projects');
    Route::post('/logout', LogoutController::class)->name('logout');

    Route::livewire('/projects', ProjectIndex::class)->name('projects.index');
    Route::livewire('/projects/new', ProjectForm::class)->name('projects.create');
    Route::livewire('/projects/{project}', ProjectShow::class)->name('projects.show');
    Route::livewire('/projects/{project}/edit', ProjectForm::class)->name('projects.edit');

    Route::get('/projects/{project}/report', [ProjectReportController::class, 'show'])->name('projects.report');
    Route::get('/projects/{project}/report.pdf', [ProjectReportController::class, 'pdf'])->name('projects.report.pdf');
    Route::get('/projects/{project}/spec.json', ProjectSpecDownloadController::class)->name('projects.spec.download');

    Route::livewire('/settings/tokens', ApiTokens::class)->name('settings.tokens');
});
