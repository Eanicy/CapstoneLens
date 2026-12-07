<?php

use App\Http\Controllers\Admin\AuditLogController;
use App\Http\Controllers\Admin\RoleManagementController;
use App\Http\Controllers\Admin\UserManagementController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\FacultyReviewController;
use App\Http\Controllers\FinalManuscriptController;
use App\Http\Controllers\ManuscriptController;
use App\Http\Controllers\ManuscriptViewerController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ProposalController;
use App\Http\Controllers\ProposalFileController;
use App\Http\Controllers\ReviewerAssignmentController;
use App\Http\Controllers\SimilarityController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function (): void {
    Route::get('/login', [AuthController::class, 'createLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:6,1')->name('login.store');
    Route::get('/register', [AuthController::class, 'createRegistration'])->name('register');
    Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:6,1')->name('register.store');
});

Route::middleware(['auth', 'active'])->group(function (): void {
    Route::get('/', [DashboardController::class, 'show'])->name('dashboard');
    Route::get('/profile', [ProfileController::class, 'show'])->name('profile');
    Route::put('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::put('/profile/password', [ProfileController::class, 'updatePassword'])->name('profile.password.update');
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
    Route::get('/submit-idea', [ProposalController::class, 'create'])->name('submit-idea');
    Route::post('/submit-idea/draft', [ProposalController::class, 'store'])->name('proposal.draft');
    Route::post('/submit-idea/submit', [ProposalController::class, 'submit'])->name('proposal.submit');
    Route::get('/assessment-result', [ProposalController::class, 'assessment'])->name('assessment-result');
});

Route::middleware(['auth', 'active'])->group(function (): void {
    // Legacy similarity reports and implementation remain in storage/code, but
    // the standalone student page has been retired in favour of the assessment.
    Route::redirect('/similarity-result', '/assessment-result')->name('similarity-result');
    Route::redirect('/similarity-history', '/assessment-result')->name('similarity-history');
    Route::get('/similarity-reports/{report}/export', [SimilarityController::class, 'export'])->name('similarity-report.export');
    Route::post('/similarity/upload', [SimilarityController::class, 'upload'])->name('similarity.upload');
    Route::post('/similarity/analyze', [SimilarityController::class, 'analyze'])->name('similarity.analyze');
    Route::get('/proposals/{proposal}/documents/{document}', [ProposalFileController::class, 'document'])->name('proposal.documents.show');
    Route::get('/proposals/{proposal}/pitch/{pitch}', [ProposalFileController::class, 'pitch'])->name('proposal.pitch.show');
    Route::get('/repository', [ManuscriptController::class, 'index'])->name('repository.index');
    Route::middleware('permission:manuscript.finalize')->group(function (): void {
        Route::get('/repository/intake', [FinalManuscriptController::class, 'index'])->name('repository.intake.index');
        Route::get('/repository/intake/create', [FinalManuscriptController::class, 'create'])->name('repository.intake.create');
        Route::post('/repository/intake', [FinalManuscriptController::class, 'store'])->name('repository.intake.store');
        Route::get('/repository/intake/{manuscript}', [FinalManuscriptController::class, 'show'])->name('repository.intake.show');
        Route::put('/repository/intake/{manuscript}/metadata', [FinalManuscriptController::class, 'verifyMetadata'])->name('repository.intake.metadata');
        Route::post('/repository/intake/{manuscript}/similarity', [FinalManuscriptController::class, 'runSimilarity'])->name('repository.intake.similarity');
        Route::post('/repository/intake/{manuscript}/decision', [FinalManuscriptController::class, 'decide'])->name('repository.intake.decision');
    });
    Route::get('/repository/{manuscript}/viewer', [ManuscriptViewerController::class, 'show'])
        ->middleware('viewer-csp')
        ->name('repository.viewer');
    Route::get('/repository/{manuscript}/viewer/pages/{page}', [ManuscriptViewerController::class, 'page'])
        ->whereNumber('page')
        ->middleware(['signed', 'throttle:viewer-pages'])
        ->name('repository.viewer.page');
    Route::get('/repository/{manuscript}', [ManuscriptController::class, 'show'])->name('repository.show');
});

Route::middleware(['auth', 'active', 'permission:proposal.view-assigned'])->group(function (): void {
    Route::get('/faculty/reviews', [FacultyReviewController::class, 'index'])->name('faculty.reviews.index');
    Route::get('/faculty/reviews/{proposal}', [FacultyReviewController::class, 'show'])->name('faculty.reviews.show');
    Route::post('/faculty/reviews/{proposal}', [FacultyReviewController::class, 'store'])->name('faculty.reviews.store');
});

Route::middleware(['auth', 'active', 'permission:reviewer.assign'])->group(function (): void {
    Route::get('/admin/reviewer-assignments', [ReviewerAssignmentController::class, 'index'])->name('admin.reviewer-assignments.index');
    Route::post('/admin/proposals/{proposal}/reviewers', [ReviewerAssignmentController::class, 'store'])->name('admin.reviewer-assignments.store');
});

Route::middleware(['auth', 'active', 'permission:user.manage'])->group(function (): void {
    Route::get('/admin/users', [UserManagementController::class, 'index'])->name('admin.users.index');
    Route::put('/admin/users/{user}', [UserManagementController::class, 'update'])->name('admin.users.update');
});

Route::middleware(['auth', 'active', 'permission:role.manage'])->group(function (): void {
    Route::get('/admin/roles', [RoleManagementController::class, 'index'])->name('admin.roles.index');
    Route::put('/admin/roles/{role}', [RoleManagementController::class, 'update'])->name('admin.roles.update');
});

Route::middleware(['auth', 'active', 'permission:audit.view'])->group(function (): void {
    Route::get('/admin/audit-log', [AuditLogController::class, 'index'])->name('admin.audit-logs.index');
});
