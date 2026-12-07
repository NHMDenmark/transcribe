<?php

use App\Http\Controllers\Api\TranscriptionController;
use Illuminate\Support\Facades\Route;

/*
 * The API: transcribing with a user's key (docs/api.md). Everything is under /api and answers in JSON; the pages and
 * their own endpoints are in routes/web.php.
 */
// the OpenAPI description needs no key: it is what a program (or the page /api-docs) reads before it has one
Route::get('v1/openapi.json', [\App\Http\Controllers\ApiDocsController::class, 'spec']);

Route::prefix('v1')->middleware(['auth:sanctum', \App\Http\Middleware\RequireApiKey::class])->group(function () {
    Route::get('me', [TranscriptionController::class, 'me']);
    Route::get('projects', [TranscriptionController::class, 'projects']);
    Route::get('projects/{project}', [TranscriptionController::class, 'project']);
    Route::get('projects/{project}/next', [TranscriptionController::class, 'next']);
    Route::post('projects/{project}/specimens/{specimen}/submissions', [TranscriptionController::class, 'submit']);
    Route::post('projects/{project}/specimens/{specimen}/skip', [TranscriptionController::class, 'skip']);
});
