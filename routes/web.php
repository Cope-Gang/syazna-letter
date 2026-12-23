<?php

use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\DepartmentController;
use App\Http\Controllers\GeneratedLetterController;
use App\Http\Controllers\Letter\TemplateContentUploadController;
use App\Http\Controllers\Letter\TemplateController;
use App\Http\Controllers\Letter\TemplateDownloadController;
use App\Http\Controllers\LetterRequestController;
use App\Http\Controllers\LocaleSwitchController;
use App\Http\Controllers\MaintenanceController;
use App\Http\Controllers\MemberManagementController;
use App\Http\Controllers\OrganizationsController;
use App\Http\Controllers\OrganizationSwitchController;
use App\Http\Controllers\SuperAdminController;
use App\Http\Controllers\SystemMaintenanceController;
use App\Http\Controllers\WorkspaceController;
use App\Models\LetterTemplate;
use Illuminate\Support\Facades\Route;

Route::view('/access-denied', 'auth.access-denied')->name('access.denied');
Route::get('/login', [AuthenticatedSessionController::class, 'create'])->name('login');
Route::post('/login', [AuthenticatedSessionController::class, 'store'])->middleware('guest')->name('login.store');
Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])->middleware('auth')->name('logout');

Route::middleware(['letter.access', 'letter.maintenance'])->group(function () {
    Route::get('/', [WorkspaceController::class, 'dashboard'])->name('home');
    Route::get('/system-maintenance', [SystemMaintenanceController::class, 'show'])
        ->name('system.maintenance');
    Route::get('/maintenance', [MaintenanceController::class, 'index'])
        ->middleware('can:letter.system.maintenance')
        ->name('maintenance.index');
    Route::patch('/maintenance/system-mode', [MaintenanceController::class, 'updateSystemMaintenanceMode'])
        ->middleware(['can:letter.system.maintenance', 'can:letter.organization.maintenance.manage'])
        ->name('maintenance.system-mode');
    Route::post('/maintenance/categories', [MaintenanceController::class, 'storeCategory'])
        ->middleware('can:letter.system.maintenance')
        ->name('maintenance.categories.store');
    Route::put('/maintenance/categories/{category}', [MaintenanceController::class, 'updateCategory'])
        ->middleware('can:letter.system.maintenance')
        ->where('category', '[a-z0-9][a-z0-9-]{0,39}')
        ->name('maintenance.categories.update');
    Route::delete('/maintenance/categories/{category}', [MaintenanceController::class, 'destroyCategory'])
        ->middleware('can:letter.system.maintenance')
        ->where('category', '[a-z0-9][a-z0-9-]{0,39}')
        ->name('maintenance.categories.destroy');
    Route::patch('/maintenance/categories/{category}/status', [MaintenanceController::class, 'updateCategoryStatus'])
        ->middleware('can:letter.system.maintenance')
        ->where('category', '[a-z0-9][a-z0-9-]{0,39}')
        ->name('maintenance.categories.status');
    Route::post('/maintenance/types', [MaintenanceController::class, 'storeType'])
        ->middleware('can:letter.system.maintenance')
        ->name('maintenance.types.store');
    Route::put('/maintenance/types/{type}', [MaintenanceController::class, 'updateType'])
        ->middleware('can:letter.system.maintenance')
        ->where('type', '[a-z0-9][a-z0-9-]{0,59}')
        ->name('maintenance.types.update');
    Route::delete('/maintenance/types/{type}', [MaintenanceController::class, 'destroyType'])
        ->middleware('can:letter.system.maintenance')
        ->where('type', '[a-z0-9][a-z0-9-]{0,59}')
        ->name('maintenance.types.destroy');
    Route::patch('/maintenance/types/{type}/status', [MaintenanceController::class, 'updateTypeStatus'])
        ->middleware('can:letter.system.maintenance')
        ->where('type', '[a-z0-9][a-z0-9-]{0,59}')
        ->name('maintenance.types.status');
    Route::post('/locale/switch', LocaleSwitchController::class)->name('locale.switch');
    Route::post('/organizations/switch', OrganizationSwitchController::class)->name('organizations.switch');
    Route::get('/syazna/super-admin/dashboard', [SuperAdminController::class, 'dashboard'])
        ->middleware('can:letter.super-admin')
        ->name('syazna.super-admin.dashboard');
    Route::get('/syazna/super-admin', [SuperAdminController::class, 'index'])
        ->middleware('can:letter.super-admin')
        ->name('syazna.super-admin.index');
    Route::post('/syazna/super-admin/reference-codes/backfill', [SuperAdminController::class, 'backfillReferenceCodes'])
        ->middleware('can:letter.super-admin')
        ->name('syazna.super-admin.reference-codes.backfill');
    Route::get('/syazna/organizations', [OrganizationsController::class, 'index'])
        ->middleware('can:letter.organization.settings.manage')
        ->name('syazna.organizations.index');
    Route::post('/syazna/organizations', [OrganizationsController::class, 'store'])
        ->middleware('can:letter.organization.settings.manage')
        ->name('syazna.organizations.store');
    Route::put('/syazna/organizations/{organization}', [OrganizationsController::class, 'update'])
        ->middleware('can:letter.organization.settings.manage')
        ->where('organization', '[0-7][0-9A-HJKMNP-TV-Za-hjkmnp-tv-z]{25}')
        ->name('syazna.organizations.update');
    Route::patch('/syazna/organizations/{organization}/status', [OrganizationsController::class, 'toggleStatus'])
        ->middleware('can:letter.organization.settings.manage')
        ->where('organization', '[0-7][0-9A-HJKMNP-TV-Za-hjkmnp-tv-z]{25}')
        ->name('syazna.organizations.status');
    Route::post('/syazna/organizations/{organization}/subsidiaries', [OrganizationsController::class, 'storeSubsidiary'])
        ->middleware('can:letter.organization.settings.manage')
        ->where('organization', '[0-7][0-9A-HJKMNP-TV-Za-hjkmnp-tv-z]{25}')
        ->name('syazna.organizations.subsidiaries.store');
    Route::put('/syazna/organizations/{organization}/subsidiaries/{subsidiary}', [OrganizationsController::class, 'updateSubsidiary'])
        ->middleware('can:letter.organization.settings.manage')
        ->where('organization', '[0-7][0-9A-HJKMNP-TV-Za-hjkmnp-tv-z]{25}')
        ->where('subsidiary', '[0-7][0-9A-HJKMNP-TV-Za-hjkmnp-tv-z]{25}')
        ->name('syazna.organizations.subsidiaries.update');
    Route::patch('/syazna/organizations/{organization}/subsidiaries/{subsidiary}/status', [OrganizationsController::class, 'toggleSubsidiaryStatus'])
        ->middleware('can:letter.organization.settings.manage')
        ->where('organization', '[0-7][0-9A-HJKMNP-TV-Za-hjkmnp-tv-z]{25}')
        ->where('subsidiary', '[0-7][0-9A-HJKMNP-TV-Za-hjkmnp-tv-z]{25}')
        ->name('syazna.organizations.subsidiaries.status');

    Route::get('/generated-letters', [GeneratedLetterController::class, 'index'])
        ->middleware('can:letter.generated-letters.view')
        ->name('generated-letters.index');
    Route::get('/generated-letters/{generatedLetter}/view', [GeneratedLetterController::class, 'preview'])
        ->where('generatedLetter', '[0-7][0-9A-HJKMNP-TV-Za-hjkmnp-tv-z]{25}')
        ->name('generated-letters.preview');
    Route::get('/generated-letters/{generatedLetter}/download', [GeneratedLetterController::class, 'download'])
        ->where('generatedLetter', '[0-7][0-9A-HJKMNP-TV-Za-hjkmnp-tv-z]{25}')
        ->name('generated-letters.download');
    Route::post('/generated-letters/{generatedLetter}/regenerate', [GeneratedLetterController::class, 'regenerate'])
        ->where('generatedLetter', '[0-7][0-9A-HJKMNP-TV-Za-hjkmnp-tv-z]{25}')
        ->name('generated-letters.regenerate');

    Route::get('/templates', [TemplateController::class, 'index'])
        ->middleware('can:viewAny,'.LetterTemplate::class)
        ->name('templates.index');
    Route::get('/templates/create', [TemplateController::class, 'create'])
        ->middleware('can:create,'.LetterTemplate::class)
        ->name('templates.create');
    Route::post('/templates', [TemplateController::class, 'store'])
        ->middleware('can:create,'.LetterTemplate::class)
        ->name('templates.store');
    Route::get('/templates/{template}/download/{format}', TemplateDownloadController::class)
        ->middleware('can:viewAny,'.LetterTemplate::class)
        ->where('template', '[0-7][0-9A-HJKMNP-TV-Za-hjkmnp-tv-z]{25}')
        ->where('format', 'pdf|docx')
        ->name('templates.download');
    Route::put('/template-uploads/{uploadId}/chunks/{chunkIndex}/{chunkCount}', [TemplateContentUploadController::class, 'storeChunk'])
        ->middleware('can:letter.templates.manage')
        ->where('uploadId', '[0-9a-fA-F-]{36}')
        ->whereNumber('chunkIndex')
        ->whereNumber('chunkCount')
        ->name('templates.uploads.chunks');
    Route::delete('/template-uploads/{uploadId}', [TemplateContentUploadController::class, 'destroy'])
        ->middleware('can:letter.templates.manage')
        ->where('uploadId', '[0-9a-fA-F-]{36}')
        ->name('templates.uploads.destroy');
    Route::get('/templates/{template}/edit', [TemplateController::class, 'edit'])
        ->middleware('can:letter.templates.manage')
        ->where('template', '[0-7][0-9A-HJKMNP-TV-Za-hjkmnp-tv-z]{25}')
        ->name('templates.edit');
    Route::put('/templates/{template}', [TemplateController::class, 'update'])
        ->middleware('can:letter.templates.manage')
        ->where('template', '[0-7][0-9A-HJKMNP-TV-Za-hjkmnp-tv-z]{25}')
        ->name('templates.update');
    Route::delete('/templates/{template}', [TemplateController::class, 'destroy'])
        ->middleware('can:letter.templates.manage')
        ->where('template', '[0-7][0-9A-HJKMNP-TV-Za-hjkmnp-tv-z]{25}')
        ->name('templates.destroy');
    Route::post('/templates/{template}/publish', [TemplateController::class, 'publish'])
        ->middleware('can:letter.templates.manage')
        ->where('template', '[0-7][0-9A-HJKMNP-TV-Za-hjkmnp-tv-z]{25}')
        ->name('templates.publish');

    Route::get('/letters/request', [LetterRequestController::class, 'index'])
        ->name('letter-requests.index');
    Route::get('/letters/request/{template}', [LetterRequestController::class, 'create'])
        ->where('template', '[0-7][0-9A-HJKMNP-TV-Za-hjkmnp-tv-z]{25}')
        ->name('letter-requests.create');
    Route::get('/letters/request/{template}/recipient-data', [LetterRequestController::class, 'recipientData'])
        ->where('template', '[0-7][0-9A-HJKMNP-TV-Za-hjkmnp-tv-z]{25}')
        ->name('letter-requests.recipient-data');
    Route::post('/letters/request/{template}', [LetterRequestController::class, 'store'])
        ->where('template', '[0-7][0-9A-HJKMNP-TV-Za-hjkmnp-tv-z]{25}')
        ->name('letter-requests.store');

    Route::get('/account', [WorkspaceController::class, 'account'])->name('account');
    Route::get('/help', [WorkspaceController::class, 'help'])->name('help');

    Route::get('/administration/departments', [DepartmentController::class, 'index'])
        ->middleware('can:letter.departments.manage')
        ->name('admin.departments.index');
    Route::get('/administration/departments/create', [DepartmentController::class, 'create'])
        ->middleware('can:letter.departments.manage')
        ->name('admin.departments.create');
    Route::post('/administration/departments', [DepartmentController::class, 'store'])
        ->middleware('can:letter.departments.manage')
        ->name('admin.departments.store');
    Route::get('/administration/departments/{department}/edit', [DepartmentController::class, 'edit'])
        ->middleware('can:letter.departments.manage')
        ->where('department', '[0-7][0-9A-HJKMNP-TV-Za-hjkmnp-tv-z]{25}')
        ->name('admin.departments.edit');
    Route::put('/administration/departments/{department}', [DepartmentController::class, 'update'])
        ->middleware('can:letter.departments.manage')
        ->where('department', '[0-7][0-9A-HJKMNP-TV-Za-hjkmnp-tv-z]{25}')
        ->name('admin.departments.update');

    Route::get('/administration/members', [WorkspaceController::class, 'members'])
        ->middleware('can:letter.members.view')
        ->name('admin.members');
    Route::post('/administration/members', [MemberManagementController::class, 'store'])
        ->middleware('can:letter.members.view')
        ->name('admin.members.store');
    Route::put('/administration/members/{membership}', [MemberManagementController::class, 'update'])
        ->middleware('can:letter.members.view')
        ->where('membership', '[0-7][0-9A-HJKMNP-TV-Za-hjkmnp-tv-z]{25}')
        ->name('admin.members.update');
    Route::get('/administration/access', [WorkspaceController::class, 'access'])
        ->middleware('can:letter.access.manage')
        ->name('admin.access');
    Route::put('/administration/access/{membership}/permissions', [WorkspaceController::class, 'updateMemberPermissions'])
        ->middleware('can:letter.access.manage')
        ->where('membership', '[0-7][0-9A-HJKMNP-TV-Za-hjkmnp-tv-z]{25}')
        ->name('admin.access.member-permissions.update');
    Route::get('/administration/activity', [WorkspaceController::class, 'activity'])
        ->middleware('can:letter.activity.view')
        ->name('admin.activity');
});
