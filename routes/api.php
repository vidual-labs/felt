<?php

use App\Http\Controllers\Api\ProjectController;
use App\Http\Controllers\Api\ProjectSpecController;
use App\Http\Controllers\Api\ProjectSpecDiffController;
use Illuminate\Support\Facades\Route;

/*
 * Read-only API for other vidual labs tools. Authenticate with a Sanctum personal access token
 * that carries the `spec:read` ability (Settings → API tokens, or `php artisan felt:token`).
 */
Route::middleware(['auth:sanctum', 'abilities:spec:read', 'throttle:api'])->name('api.')->group(function (): void {
    Route::get('/projects', [ProjectController::class, 'index'])->name('projects.index');
    Route::get('/projects/{project}/spec', [ProjectSpecController::class, 'show'])->name('projects.spec');
    Route::get('/projects/{project}/spec/diff', [ProjectSpecDiffController::class, 'show'])->name('projects.spec.diff');
});
