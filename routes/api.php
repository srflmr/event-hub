<?php

use App\Http\Controllers\Api\V1\Admin\EventController as AdminEventController;
use App\Http\Controllers\Api\V1\Admin\EventSubmissionController as AdminEventSubmissionController;
use App\Http\Controllers\Api\V1\Admin\ReviewController as AdminReviewController;
use App\Http\Controllers\Api\V1\EventController;
use App\Http\Controllers\Api\V1\Manage\AttendanceController as ManageAttendanceController;
use App\Http\Controllers\Api\V1\Manage\EventController as ManageEventController;
use App\Http\Controllers\Api\V1\Manage\RegistrationController as ManageRegistrationController;
use App\Http\Controllers\Api\V1\Manage\ReviewController as ManageReviewController;
use App\Http\Controllers\Api\V1\Manage\SubmissionController as ManageSubmissionController;
use App\Http\Controllers\Api\V1\RegistrationController;
use App\Http\Controllers\Api\V1\ReviewController;
use App\Http\Controllers\Api\V1\WaitlistController;
use App\Http\Middleware\EnsureEventIsPublished;
use App\Http\Middleware\EnsureManagesEvent;
use App\Http\Middleware\EnsureTokenScope;
use App\Models\EventSubmission;
use Illuminate\Support\Facades\Route;

// Laravel adds the /api prefix.
Route::prefix('v1')
    ->name('api.v1.')
    ->group(function () {
        // Public, without a token.
        Route::get('/events', [EventController::class, 'index'])->name('events.index');
        Route::get('/events/{event}', [EventController::class, 'show'])
            ->whereNumber('event')
            ->middleware(EnsureEventIsPublished::class)
            ->name('events.show');

        Route::middleware(['auth:sanctum', EnsureTokenScope::class.':participant'])->group(function () {
            Route::get('/registrations', [RegistrationController::class, 'index'])->name('registrations.index');

            Route::prefix('events/{event}')
                ->whereNumber('event')
                ->middleware(EnsureEventIsPublished::class)
                ->name('events.')
                ->group(function () {
                    Route::post('/registration', [RegistrationController::class, 'store'])->name('registration.store');
                    Route::delete('/registration', [RegistrationController::class, 'destroy'])->name('registration.destroy');
                    Route::post('/waitlist', [WaitlistController::class, 'store'])->name('waitlist.store');
                    Route::delete('/waitlist', [WaitlistController::class, 'destroy'])->name('waitlist.destroy');
                    Route::post('/review', [ReviewController::class, 'store'])->name('review.store');
                    Route::put('/review', [ReviewController::class, 'update'])->name('review.update');
                    Route::delete('/review', [ReviewController::class, 'destroy'])->name('review.destroy');
                });
        });

        Route::middleware(['auth:sanctum', EnsureTokenScope::class.':manager'])
            ->prefix('manage/events')
            ->name('manage.events.')
            ->group(function () {
                Route::get('/', [ManageEventController::class, 'index'])->name('index');
                Route::post('/', [ManageEventController::class, 'store'])->name('store');

                // The ability is the method of EventPolicy that must allow the action now.
                Route::prefix('{event}')->whereNumber('event')->scopeBindings()->group(function () {
                    Route::middleware(EnsureManagesEvent::class)->group(function () {
                        Route::get('/', [ManageEventController::class, 'show'])->name('show');
                        Route::post('/submissions', [ManageSubmissionController::class, 'store'])->name('submissions.store');
                        Route::get('/registrations', [ManageRegistrationController::class, 'index'])->name('registrations.index');
                        Route::get('/reviews', [ManageReviewController::class, 'index'])->name('reviews.index');
                    });
                    Route::put('/', [ManageEventController::class, 'update'])
                        ->middleware(EnsureManagesEvent::class.':update')
                        ->name('update');
                    Route::post('/attendance-code', [ManageAttendanceController::class, 'replaceCode'])
                        ->middleware(EnsureManagesEvent::class.':regenerateAttendanceCode')
                        ->name('attendance-code');
                    Route::middleware(EnsureManagesEvent::class.':changeAttendance')->group(function () {
                        Route::post('/attendance', [ManageAttendanceController::class, 'storeWalkIn'])->name('attendance.walk-in');
                        Route::post('/registrations/{registration}/attendance', [ManageAttendanceController::class, 'store'])
                            ->whereNumber('registration')
                            ->name('attendance.store');
                    });
                });
            });

        // The policy checks the account itself. A scope alone gives nobody the rights of an admin.
        Route::middleware(['auth:sanctum', EnsureTokenScope::class.':admin', 'can:viewAny,'.EventSubmission::class])
            ->prefix('admin')
            ->name('admin.')
            ->group(function () {
                Route::get('/events', [AdminEventController::class, 'index'])->name('events.index');
                Route::prefix('events/{event}')->whereNumber('event')->name('events.')->scopeBindings()->group(function () {
                    Route::get('/', [AdminEventController::class, 'show'])->name('show');
                    Route::get('/reviews', [AdminReviewController::class, 'index'])->name('reviews.index');
                    Route::delete('/reviews/{review}', [AdminReviewController::class, 'destroy'])->whereNumber('review')->name('reviews.destroy');
                });

                Route::get('/event-submissions', [AdminEventSubmissionController::class, 'index'])->name('event-submissions.index');
                Route::prefix('event-submissions/{submission}')->whereNumber('submission')->name('event-submissions.')->group(function () {
                    Route::get('/', [AdminEventSubmissionController::class, 'show'])->name('show');
                    Route::post('/approve', [AdminEventSubmissionController::class, 'approve'])->name('approve');
                    Route::post('/reject', [AdminEventSubmissionController::class, 'reject'])->name('reject');
                });
            });
    });
