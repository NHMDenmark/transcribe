<?php

use Illuminate\Support\Facades\Route;

use App\Http\Controllers\Auth\SocialiteController;
use App\Http\Controllers\SpecimensController;

/*
| Web routes. The addresses the application builds follow APP_URL (AppServiceProvider::forcePublicScheme).
*/

// the registration routes exist always; RegisterController answers 404 unless an administrator switched self-registration on
Auth::routes(['register' => true, 'verify' => true]);

Route::get('/email/verify', function () {
    return view('auth.verify');
})->middleware('auth')->name('verification.notice');

// sign-in through an external provider (Socialite)
Route::prefix('auth')->group(function () {
    
    // sends the person to the provider (e.g. /auth/google/redirect)
    Route::get('/{provider}/redirect', [SocialiteController::class, 'redirect'])
        ->name('social.redirect');

    // where the provider sends them back (e.g. /auth/google/callback)
    Route::get('/{provider}/callback', [SocialiteController::class, 'callback'])
        ->name('social.callback');
});

Route::group(['middleware' => ['auth.or.public']], function() //login required, except on the pages the "anonymous access" setting opens (config/access.php)
{

Route::middleware('can:manage-users')->group(function () {
    Route::get('/users', [App\Http\Controllers\UsersController::class, 'index']);
    Route::post('/user_edit', [App\Http\Controllers\UsersController::class, 'save']);
    Route::post('/user_anonymize', [App\Http\Controllers\UsersController::class, 'anonymize']);
    Route::resource('user_categories', App\Http\Controllers\UserCategoriesController::class)->only(['index', 'store', 'destroy']);
});
Route::post('/set_field_view', [App\Http\Controllers\UsersController::class, 'setFieldView']);
Route::post('/toggle_field_ban', [App\Http\Controllers\UsersController::class, 'toggleFieldBan']);

Route::get('/profile', [App\Http\Controllers\ProfileController::class, 'edit']);
Route::patch('/profile', [App\Http\Controllers\ProfileController::class, 'update']);
Route::put('/profile/password', [App\Http\Controllers\ProfileController::class, 'updatePassword']);
Route::post('/profile/avatar', [App\Http\Controllers\ProfileController::class, 'updateAvatar']);
Route::delete('/profile/avatar', [App\Http\Controllers\ProfileController::class, 'removeAvatar']);
Route::delete('/profile', [App\Http\Controllers\ProfileController::class, 'destroy']);
Route::delete('/profile/api-keys/{id}', [App\Http\Controllers\ApiKeysController::class, 'destroyOwn']);
Route::middleware('can:manage-api-keys')->group(function () {
    Route::get('/api-keys', [App\Http\Controllers\ApiKeysController::class, 'index']);
    Route::post('/api-keys', [App\Http\Controllers\ApiKeysController::class, 'store']);
    Route::post('/api-keys/{id}/rotate', [App\Http\Controllers\ApiKeysController::class, 'rotate']);
    Route::delete('/api-keys/{id}', [App\Http\Controllers\ApiKeysController::class, 'destroy']);
});

Route::get('/dashboard', [App\Http\Controllers\UsersController::class, 'dashboard']);
Route::get('/dashboard/csv', [App\Http\Controllers\UsersController::class, 'my_submissions_csv']);
Route::get('/dashboard/json', [App\Http\Controllers\UsersController::class, 'my_submissions_json']);
Route::get('/all_submissions', [App\Http\Controllers\UsersController::class, 'all_submissions'])->middleware('can:view-project-submissions');
Route::get('/all_submissions/csv', [App\Http\Controllers\UsersController::class, 'all_submissions_csv'])->middleware('can:view-project-submissions');
Route::get('/all_submissions/json', [App\Http\Controllers\UsersController::class, 'all_submissions_json'])->middleware('can:view-project-submissions');

Route::get('/my_stats', [App\Http\Controllers\UsersController::class, 'stats']);
Route::get('/all_stats', [App\Http\Controllers\UsersController::class, 'all_stats'])->middleware('can:view-all-submissions');

Route::get('/home', [App\Http\Controllers\HomeController::class, 'index'])->name('home');
Route::get('/', [App\Http\Controllers\PagesController::class, 'index']);

// the menu tree and the pages in it
Route::middleware('can:manage-content')->group(function () {
    Route::post('navigation/sort', [App\Http\Controllers\NavigationController::class, 'sort']);
    Route::resource('navigation', App\Http\Controllers\NavigationController::class)->except(['show']);
    Route::post('contents/sort', [App\Http\Controllers\ContentItemsController::class, 'sort']);
    Route::resource('contents', App\Http\Controllers\ContentItemsController::class)->except(['show']);
    // the editor's "browse the server" popup: images and files under public/uploads
    Route::get('editor-files', [App\Http\Controllers\EditorFilesController::class, 'browse']);
    Route::post('editor-files/upload', [App\Http\Controllers\EditorFilesController::class, 'upload']);
    Route::post('editor-files/delete', [App\Http\Controllers\EditorFilesController::class, 'delete']);
    Route::post('editor-files/create-folder', [App\Http\Controllers\EditorFilesController::class, 'createFolder']);
    Route::post('editor-files/delete-folder', [App\Http\Controllers\EditorFilesController::class, 'deleteFolder']);
    Route::post('footer/sort', [App\Http\Controllers\FooterBlocksController::class, 'sort']);
    Route::resource('footer', App\Http\Controllers\FooterBlocksController::class)->except(['show']);
});

Route::resource('projects', App\Http\Controllers\ProjectsController::class);
Route::get('projects/{project_id}/start', [App\Http\Controllers\ProjectsController::class, 'start']);
Route::post('update_specimens_submit', [App\Http\Controllers\ProjectsController::class, 'update_specimens_submit']);
Route::get('project_update_specimens/{project_id}', [App\Http\Controllers\ProjectsController::class, 'update_specimens']);
Route::get('/projects/{project_id}/upload', [App\Http\Controllers\ProjectsController::class, 'data_upload_form'])->name('upload');
Route::post('/import', [App\Http\Controllers\ProjectsController::class, 'import'])->name('import');
Route::get('/projects/{project_id}/specimens', [App\Http\Controllers\ProjectsController::class, 'specimens'])->name('specimens');
Route::get('/projects/{project_id}/fields', [App\Http\Controllers\ProjectsController::class, 'fields'])->name('fields');
Route::post('/project_update_fields', [App\Http\Controllers\ProjectsController::class, 'update_fields'])->name('update_fields');

Route::get('projects/{project_id}/{id}/{field?}/', [App\Http\Controllers\SpecimensController::class, 'show'])->name('show');
Route::post('store_user_response', [App\Http\Controllers\SpecimensController::class, 'store'])->name('store');
Route::post('choose_value', [App\Http\Controllers\SpecimensController::class, 'choose_value'])->name('choose_value');

Route::resource('languages', App\Http\Controllers\LanguagesController::class)->middleware('can:manage-languages');
Route::middleware('can:edit-dialogs')->group(function () {
    Route::get('dialogs/{language_id}', [App\Http\Controllers\DialogsController::class, 'show']);
    Route::post('editdialog', [App\Http\Controllers\DialogsController::class, 'update']);
    Route::post('editdialog_inline', [App\Http\Controllers\DialogsController::class, 'store']);
    Route::get('dialog_values/{identifier}', [App\Http\Controllers\DialogsController::class, 'values']);
});

Route::middleware('can:manage-fields')->group(function () {
    Route::get('/fields', [App\Http\Controllers\FieldsController::class, 'show']);
    Route::post('/field_edit', [App\Http\Controllers\FieldsController::class, 'save']);
    Route::post('/api_field_edit', [App\Http\Controllers\FieldsController::class, 'api_field_edit']);
    Route::post('/fields_sort', [App\Http\Controllers\FieldsController::class, 'save_order']);
    Route::get('/field_submitted_values/{id}', [App\Http\Controllers\FieldsController::class, 'submitted_values']);
    Route::post('/field_delete', [App\Http\Controllers\FieldsController::class, 'delete_field']);

    Route::get('/api_get-table-ranks/{table}', [App\Http\Controllers\FieldsController::class, 'getTableRanks']);
    Route::get('/api_get-table-required-fields/{table}',
        [App\Http\Controllers\FieldsController::class, 'getTableRequiredFields']);
    Route::get('/api_get-related-options/{table}',
        [App\Http\Controllers\FieldsController::class, 'getRelatedOptions']);
});

// the page opens for root (branding) and for admins (access); each form is saved under its own capability
Route::get('/settings', [App\Http\Controllers\SettingsController::class, 'edit']);
Route::post('/settings', [App\Http\Controllers\SettingsController::class, 'update'])->middleware('can:manage-settings');
Route::post('/settings/access', [App\Http\Controllers\SettingsController::class, 'updateAccess'])->middleware('can:manage-access');
Route::post('/settings/scheduling', [App\Http\Controllers\SettingsController::class, 'updateScheduling'])->middleware('can:manage-access');
Route::post('/settings/registration', [App\Http\Controllers\SettingsController::class, 'updateRegistration'])->middleware('can:manage-access');

Route::get('autocomplete', [App\Http\Controllers\SpecimensController::class, 'autocomplete'])->name('autocomplete');
Route::get('autocomplete_comments',  [SpecimensController::class, 'autocomplete_comments'])->name('autocomplete_comments');
Route::post('submit_comment', [App\Http\Controllers\SpecimensController::class, 'submit_comment']);
Route::post('delete_comment', [App\Http\Controllers\SpecimensController::class, 'delete_comment']);
Route::get('comments', [App\Http\Controllers\CommentsController::class, 'index']);

Route::middleware('can:run-sync')->group(function () {
    Route::get('/sync-runs', [App\Http\Controllers\SyncRunsController::class, 'index']);
    Route::get('/sync-runs/{run}', [App\Http\Controllers\SyncRunsController::class, 'show']);
    Route::get('/validate/manual/{id?}', [App\Http\Controllers\ManualSyncController::class, 'show']);
    Route::post('/validate/manual/{id}', [App\Http\Controllers\ManualSyncController::class, 'send']);

    Route::get('/validated/json', [App\Http\Controllers\ValidationController::class, 'validated_json']);
    Route::get('/validated/csv', [App\Http\Controllers\ValidationController::class, 'validated_csv']);
    Route::post('/validated/{id}/ignore', [App\Http\Controllers\ValidationController::class, 'ignore']);
});
// the validated list: everything for root/admin, only their own projects for a project manager resolving conflicts (checked in the controller)
Route::get('/validated', [App\Http\Controllers\ValidationController::class, 'index']);
Route::get('/conflicts/{id}', [App\Http\Controllers\ConflictsController::class, 'show']);
Route::post('/conflicts/{id}/overwrite', [App\Http\Controllers\ConflictsController::class, 'overwrite']);
Route::post('/conflicts/{id}/keep', [App\Http\Controllers\ConflictsController::class, 'keep']);

});

// Pages of the navigation tree: only reached by addresses nothing above answers.
Route::fallback([App\Http\Controllers\ContentController::class, 'show']);

// Swagger UI for the API (the requests it sends need a key)
Route::get('/api-docs', [App\Http\Controllers\ApiDocsController::class, 'page']);

// the guides of docs/ inside the application: each person sees the ones meant for their role
Route::get('/help/{page?}', [App\Http\Controllers\HelpController::class, 'show']);
