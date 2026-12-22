<?php

use App\Http\Controllers\Admin\ProjectController;
use App\Http\Controllers\Admin\ProposalController as AdminProposalController;
use App\Http\Controllers\Admin\StatusController;    
use App\Http\Controllers\Admin\TypeController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Admin\AllocationController;
use App\Http\Controllers\Admin\EstimatorOffDayController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Estimator\AllocationController as EstimatorAllocationController;
use App\Http\Controllers\Estimator\ProjectController as EstimatorProjectController;
use App\Http\Controllers\Admin\GcController;
use App\Http\Controllers\Settings;
use Illuminate\Support\Facades\Route;


Route::get('/', function () {
    return view('welcome');
})->name('home');

// Temporary email test route — remove after testing
Route::get('/test-email', function () {
    try {
        \Illuminate\Support\Facades\Mail::to('owenhicham@gmail.com')->send(new \App\Mail\TestMail());
        return 'Email sent successfully!';
    } catch (\Exception $e) {
        return 'Error: ' . $e->getMessage();
    }
});

Route::view('dashboard', 'dashboard')
    ->middleware(['auth', 'verified'])
    ->name('dashboard');

Route::middleware(['auth'])->group(function () {
    Route::redirect('settings', 'settings/profile');

    Route::get('settings/profile', [Settings\ProfileController::class, 'edit'])->name('settings.profile.edit');
    Route::put('settings/profile', [Settings\ProfileController::class, 'update'])->name('settings.profile.update');
    Route::delete('settings/profile', [Settings\ProfileController::class, 'destroy'])->name('settings.profile.destroy');
    Route::get('settings/password', [Settings\PasswordController::class, 'edit'])->name('settings.password.edit');
    Route::put('settings/password', [Settings\PasswordController::class, 'update'])->name('settings.password.update');
    Route::get('settings/appearance', [Settings\AppearanceController::class, 'edit'])->name('settings.appearance.edit');
});

Route::middleware(['auth', 'admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/users', [UserController::class, 'index'])->name('users.index');
    Route::get('/users/create', [UserController::class, 'create'])->name('users.create');
    Route::post('/users', [UserController::class, 'store'])->name('users.store');
    Route::get('/users/{user}', [UserController::class, 'show'])->name('users.show');
    Route::get('/users/{user}/edit', [UserController::class, 'edit'])->name('users.edit');
    Route::put('/users/{user}', [UserController::class, 'update'])->name('users.update');
    Route::delete('/users/{user}', [UserController::class, 'destroy'])->name('users.destroy');
    Route::post('/users/{user}/deactivate', [UserController::class, 'deactivate'])->name('users.deactivate');
    Route::post('/users/{user}/reactivate', [UserController::class, 'reactivate'])->name('users.reactivate');
});

Route::middleware(['auth', 'admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::resource('projects', ProjectController::class);
    Route::post('projects/{project}/remarks', [ProjectController::class, 'addRemark'])->name('projects.remarks.store');
    Route::post('projects/{project}/reopen', [ProjectController::class, 'reopen'])->name('projects.reopen');
});

Route::middleware(['auth', 'role:admin,bid_coordinator'])->prefix('admin')->name('admin.')->group(function () {
    // AG Grid trial page — registered before the resource so "grid" isn't taken as a {proposal} id.
    Route::get('proposals/grid', [AdminProposalController::class, 'grid'])->name('proposals.grid');
    Route::get('proposals/grid/data', [AdminProposalController::class, 'gridData'])->name('proposals.grid.data');
    Route::resource('proposals', AdminProposalController::class);
    Route::post('proposals/bulk-update', [AdminProposalController::class, 'bulkUpdate'])->name('proposals.bulk-update');
    Route::get('proposals/{proposal}/notes', [\App\Http\Controllers\Admin\ProposalNoteController::class, 'index'])->name('proposals.notes.index');
    Route::post('proposals/{proposal}/notes', [\App\Http\Controllers\Admin\ProposalNoteController::class, 'store'])->name('proposals.notes.store');
    Route::delete('proposals/{proposal}/notes/{note}', [\App\Http\Controllers\Admin\ProposalNoteController::class, 'destroy'])->name('proposals.notes.destroy');
    Route::get('proposals/{proposal}/notes/{note}/files/{file}', [\App\Http\Controllers\Admin\ProposalNoteController::class, 'file'])->name('proposals.notes.files.show');
    Route::get('proposals/{proposal}/follow-ups/{followUp}/preview', [AdminProposalController::class, 'previewFollowUp'])
        ->whereNumber('followUp')->name('proposals.follow-up-preview');
});

Route::middleware(['auth', 'role:admin,bid_coordinator,head_estimator'])->prefix('admin')->name('admin.')->group(function () {
    Route::resource('progress', \App\Http\Controllers\Admin\ProgressController::class);
});

Route::middleware(['auth', 'admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::resource('statuses', StatusController::class);
    Route::post('statuses/update-order', [StatusController::class, 'updateOrder'])->name('statuses.update-order');
});

Route::middleware(['auth', 'admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::resource('types', TypeController::class);
    Route::post('types/update-order', [TypeController::class, 'updateOrder'])->name('types.update-order');
});

Route::middleware(['auth', 'admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::resource('sources', \App\Http\Controllers\Admin\SourceController::class)->except('show');
    Route::post('sources/update-order', [\App\Http\Controllers\Admin\SourceController::class, 'updateOrder'])->name('sources.update-order');

    // Bid stages are managed on the same page as Sources, so no separate index.
    Route::resource('bid-stages', \App\Http\Controllers\Admin\BidStageController::class)->except(['index', 'show']);
    Route::post('bid-stages/update-order', [\App\Http\Controllers\Admin\BidStageController::class, 'updateOrder'])->name('bid-stages.update-order');

    // Platforms are managed on the same page as Sources, so no separate index.
    Route::resource('platforms', \App\Http\Controllers\Admin\PlatformController::class)->except(['index', 'show']);
    Route::post('platforms/update-order', [\App\Http\Controllers\Admin\PlatformController::class, 'updateOrder'])->name('platforms.update-order');

    // Reasons to ignore are managed on the same page as Sources, so no separate index.
    Route::post('reason-to-ignore/update-order', [\App\Http\Controllers\Admin\ReasonToIgnoreController::class, 'updateOrder'])->name('reason-to-ignore.update-order');
    Route::resource('reason-to-ignore', \App\Http\Controllers\Admin\ReasonToIgnoreController::class)
        ->parameters(['reason-to-ignore' => 'reasonToIgnore'])
        ->except(['index', 'show']);
});

// Reference section: Log Ins, Skipped GCs, Infos (admin-only). Each is a managed
// table with an Excel import; Infos also has an editable free-text Reminders panel.
Route::middleware(['auth', 'admin'])->prefix('admin/reference')->name('admin.reference.')->group(function () {
    // Shared import flow, parameterised by type.
    Route::get('{type}/import', [\App\Http\Controllers\Admin\Reference\ImportController::class, 'create'])
        ->whereIn('type', ['logins', 'skipped-gcs', 'infos'])->name('import.create');
    Route::post('{type}/import', [\App\Http\Controllers\Admin\Reference\ImportController::class, 'upload'])
        ->whereIn('type', ['logins', 'skipped-gcs', 'infos'])->name('import.upload');
    Route::post('{type}/import/commit', [\App\Http\Controllers\Admin\Reference\ImportController::class, 'commit'])
        ->whereIn('type', ['logins', 'skipped-gcs', 'infos'])->name('import.commit');

    Route::resource('logins', \App\Http\Controllers\Admin\Reference\LoginController::class)
        ->parameters(['logins' => 'login'])->except('show');

    Route::resource('skipped-gcs', \App\Http\Controllers\Admin\Reference\SkippedGcController::class)
        ->parameters(['skipped-gcs' => 'skippedGc'])->except('show');

    // Comment-style reminders on the Infos page.
    Route::post('infos/reminders', [\App\Http\Controllers\Admin\Reference\InfoController::class, 'storeReminder'])->name('infos.reminders.store');
    Route::put('infos/reminders/{reminder}', [\App\Http\Controllers\Admin\Reference\InfoController::class, 'updateReminder'])->name('infos.reminders.update');
    Route::delete('infos/reminders/{reminder}', [\App\Http\Controllers\Admin\Reference\InfoController::class, 'destroyReminder'])->name('infos.reminders.destroy');
    Route::resource('infos', \App\Http\Controllers\Admin\Reference\InfoController::class)
        ->parameters(['infos' => 'info'])->except('show');
});

Route::middleware(['auth', 'admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::resource('gcs', GcController::class);
    Route::post('gcs/{gc}/contacts', [\App\Http\Controllers\Admin\GcContactController::class, 'store'])->name('gcs.contacts.store');
    Route::put('gcs/{gc}/contacts/{contact}', [\App\Http\Controllers\Admin\GcContactController::class, 'update'])->name('gcs.contacts.update');
    Route::delete('gcs/{gc}/contacts/{contact}', [\App\Http\Controllers\Admin\GcContactController::class, 'destroy'])->name('gcs.contacts.destroy');
});

Route::middleware(['auth', 'admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/dashboard/chart-data', [DashboardController::class, 'getChartData'])->name('dashboard.chart-data');
    Route::get('/dashboard/submitted-projects', [DashboardController::class, 'submittedProjects'])->name('dashboard.submitted-projects');
    Route::get('/dashboard/all-projects', [DashboardController::class, 'allProjects'])->name('dashboard.all-projects');
    Route::get('/dashboard/proposals-list', [DashboardController::class, 'proposalsList'])->name('dashboard.proposals-list');
    Route::get('/dashboard/check-duplicates', [DashboardController::class, 'checkDuplicates'])->name('dashboard.check-duplicates');
});

Route::middleware(['auth', 'admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/reports', [\App\Http\Controllers\Admin\ReportController::class, 'index'])->name('reports.index');
    Route::get('/workload', [\App\Http\Controllers\Admin\WorkloadController::class, 'index'])->name('workload.index');
});

// Scope Review — shared between admin and estimator roles (test/beta feature, local-only for now)
Route::middleware(['auth', 'role:admin,estimator,head_estimator'])->prefix('scope-review')->name('scope-review.')->group(function () {
    Route::get('/', [\App\Http\Controllers\ScopeReviewController::class, 'index'])->name('index');
    Route::get('/stats', [\App\Http\Controllers\ScopeReviewController::class, 'stats'])->name('stats');
    Route::get('/create', [\App\Http\Controllers\ScopeReviewController::class, 'create'])->name('create');
    Route::post('/', [\App\Http\Controllers\ScopeReviewController::class, 'store'])->name('store');

    Route::prefix('import')->name('import.')->group(function () {
        Route::get('/', [\App\Http\Controllers\ScopeReviewImportController::class, 'create'])->name('create');
        Route::post('/upload', [\App\Http\Controllers\ScopeReviewImportController::class, 'upload'])->name('upload');
        Route::get('/review', [\App\Http\Controllers\ScopeReviewImportController::class, 'review'])->name('review');
        Route::post('/commit', [\App\Http\Controllers\ScopeReviewImportController::class, 'commit'])->name('commit');
    });

    Route::post('/bulk-destroy', [\App\Http\Controllers\ScopeReviewController::class, 'bulkDestroy'])->name('bulk-destroy');

    // Append-able notes on a scope review (separate from the legacy single-note fields).
    Route::post('/{scopeReview}/notes', [\App\Http\Controllers\ScopeReviewNoteController::class, 'store'])->name('notes.store');
    Route::put('/{scopeReview}/notes/{note}', [\App\Http\Controllers\ScopeReviewNoteController::class, 'update'])->name('notes.update');
    Route::delete('/{scopeReview}/notes/{note}', [\App\Http\Controllers\ScopeReviewNoteController::class, 'destroy'])->name('notes.destroy');

    Route::get('/{scopeReview}/edit', [\App\Http\Controllers\ScopeReviewController::class, 'edit'])->name('edit');
    Route::put('/{scopeReview}', [\App\Http\Controllers\ScopeReviewController::class, 'update'])->name('update');
    Route::delete('/{scopeReview}', [\App\Http\Controllers\ScopeReviewController::class, 'destroy'])->name('destroy');
});

Route::middleware(['auth', 'admin'])->prefix('admin')->name('admin.')->group(function () {
    // Hidden (link-only) tool to reconcile imported scope reviews with allocations
    // by matching project_number to job_number. Not linked from any menu.
    Route::get('/scope-reconcile', [\App\Http\Controllers\Admin\ScopeReconcileController::class, 'index'])->name('scope-reconcile.index');
    Route::post('/scope-reconcile/approve', [\App\Http\Controllers\Admin\ScopeReconcileController::class, 'approve'])->name('scope-reconcile.approve');
    Route::post('/scope-reconcile/approve-skips', [\App\Http\Controllers\Admin\ScopeReconcileController::class, 'approveSkips'])->name('scope-reconcile.approve-skips');

    Route::get('/allocation', [AllocationController::class, 'index'])->name('allocation.index');
    Route::post('/allocation', [AllocationController::class, 'store'])->name('allocation.store');
    Route::get('/allocation/monthly', [AllocationController::class, 'monthly'])->name('allocation.monthly');
    Route::get('/allocation/{allocation}/edit', [AllocationController::class, 'edit'])->name('allocation.edit');
    Route::put('/allocation/{allocation}', [AllocationController::class, 'update'])->name('allocation.update');
    Route::delete('/allocation/{allocation}', [AllocationController::class, 'destroy'])->name('allocation.destroy');
    Route::delete('/allocation/{allocation}/gc', [AllocationController::class, 'removeGc'])->name('allocation.remove-gc');

    Route::get('/off-days', [EstimatorOffDayController::class, 'index'])->name('off-days.index');
    Route::post('/off-days', [EstimatorOffDayController::class, 'store'])->name('off-days.store');
    Route::delete('/off-days/{offDay}', [EstimatorOffDayController::class, 'destroy'])->name('off-days.destroy');
});

// Estimator Routes
Route::middleware(['auth', 'role:estimator,head_estimator'])->prefix('estimator')->name('estimator.')->group(function () {
    
    // Dashboard
    Route::get('/dashboard', [EstimatorProjectController::class, 'dashboard'])->name('dashboard');
    
    // Projects
    Route::get('/projects', [EstimatorProjectController::class, 'index'])->name('projects.index');
    Route::get('/projects/{project}', [EstimatorProjectController::class, 'show'])->name('projects.show');
    
    // Status Update
    Route::patch('/projects/{project}/status', [EstimatorProjectController::class, 'updateStatus'])->name('projects.status');
    
    // Remarks
    Route::post('/projects/{project}/remarks', [EstimatorProjectController::class, 'storeRemark'])->name('projects.remarks.store');
    Route::delete('/remarks/{remark}', [EstimatorProjectController::class, 'deleteRemark'])->name('projects.remarks.destroy');
    
    // Workload
    Route::get('/workload', [EstimatorAllocationController::class, 'index'])->name('workload.index');
    Route::patch('/workload/{allocation}/status', [EstimatorAllocationController::class, 'updateStatus'])->name('workload.status');

    // Progress
    Route::get('/progress', [\App\Http\Controllers\Estimator\ProgressController::class, 'index'])->name('progress.index');
    Route::get('/progress/create', [\App\Http\Controllers\Estimator\ProgressController::class, 'create'])->name('progress.create');
    Route::post('/progress', [\App\Http\Controllers\Estimator\ProgressController::class, 'store'])->name('progress.store');
    Route::get('/progress/{progress}', [\App\Http\Controllers\Estimator\ProgressController::class, 'show'])->name('progress.show');
    Route::get('/progress/{progress}/edit', [\App\Http\Controllers\Estimator\ProgressController::class, 'edit'])->name('progress.edit');
    Route::put('/progress/{progress}', [\App\Http\Controllers\Estimator\ProgressController::class, 'update'])->name('progress.update');
    Route::delete('/progress/{progress}', [\App\Http\Controllers\Estimator\ProgressController::class, 'destroy'])->name('progress.destroy');
});
require __DIR__.'/auth.php';
