<?php

use App\Http\Controllers\Admin\AccountController;
use App\Http\Controllers\Admin\EventSubmissionController;
use App\Http\Controllers\ApiTokenController;
use App\Http\Controllers\AttendanceController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\EventController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\LateAttendanceController;
use App\Http\Controllers\Manage\AttendanceController as ManageAttendanceController;
use App\Http\Controllers\Manage\EventController as ManageEventController;
use App\Http\Controllers\Manage\LateAttendanceController as ManageLateAttendanceController;
use App\Http\Controllers\Manage\RegistrationController as ManageRegistrationController;
use App\Http\Controllers\Manage\ReviewController as ManageReviewController;
use App\Http\Controllers\Manage\SubmissionController as ManageSubmissionController;
use App\Http\Controllers\Manage\WaitlistController as ManageWaitlistController;
use App\Http\Controllers\MyEventController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\PasswordResetController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\RegistrationController;
use App\Http\Controllers\ReviewController;
use App\Http\Controllers\TeamController;
use App\Http\Controllers\TeamInvitationController;
use App\Http\Controllers\WaitlistController;
use Illuminate\Support\Facades\Route;

Route::get('/', [HomeController::class, 'index'])->name('home');
Route::get('/events/{event}', [EventController::class, 'show'])->name('events.show');

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login');
    Route::get('/register', [AuthController::class, 'showRegister'])->name('register');
    Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:register');

    Route::get('/forgot-password', [PasswordResetController::class, 'showForgotPassword'])->name('password.request');
    Route::post('/forgot-password', [PasswordResetController::class, 'sendResetLink'])
        ->middleware('throttle:password-email')
        ->name('password.email');
    Route::get('/reset-password/{token}', [PasswordResetController::class, 'showResetPassword'])->name('password.reset');
    Route::post('/reset-password', [PasswordResetController::class, 'resetPassword'])
        ->middleware('throttle:password-reset')
        ->name('password.update');
});

Route::middleware('auth')->group(function () {
    Route::get('/email/verify', [AuthController::class, 'verificationNotice'])->name('verification.notice');
    Route::get('/email/verify/{id}/{hash}', [AuthController::class, 'verifyEmail'])
        ->middleware('signed')
        ->name('verification.verify');
    Route::post('/email/verification-notification', [AuthController::class, 'resendVerification'])
        ->middleware('throttle:6,1')
        ->name('verification.send');

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::put('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::put('/profile/password', [ProfileController::class, 'updatePassword'])
        ->middleware('throttle:profile-password')
        ->name('profile.password.update');

    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::put('/notifications/read', [NotificationController::class, 'readAll'])->name('notifications.read-all');
    Route::put('/notifications/{notification}/open', [NotificationController::class, 'open'])->name('notifications.open');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/my-events', [MyEventController::class, 'index'])->name('my-events.index');

    Route::post('/events/{event}/registration', [RegistrationController::class, 'store'])
        ->middleware('throttle:registrations')
        ->name('events.registration.store');
    Route::delete('/events/{event}/registration', [RegistrationController::class, 'destroy'])
        ->middleware('throttle:registrations')
        ->name('events.registration.destroy');
    Route::post('/events/{event}/waitlist', [WaitlistController::class, 'store'])
        ->middleware('throttle:registrations')
        ->name('events.waitlist.store');
    Route::delete('/events/{event}/waitlist', [WaitlistController::class, 'destroy'])
        ->middleware('throttle:registrations')
        ->name('events.waitlist.destroy');
    Route::post('/events/{event}/attendance', [AttendanceController::class, 'store'])
        ->middleware('throttle:attendance')
        ->name('events.attendance.store');
    Route::get('/events/{event}/late-attendance', [LateAttendanceController::class, 'show'])->name('events.late-attendance.show');
    Route::post('/events/{event}/late-attendance', [LateAttendanceController::class, 'store'])
        ->middleware('throttle:late-attendance')
        ->name('events.late-attendance.store');
    Route::post('/events/{event}/review', [ReviewController::class, 'store'])
        ->middleware('throttle:reviews')
        ->name('events.review.store');
    Route::put('/events/{event}/review', [ReviewController::class, 'update'])
        ->middleware('throttle:reviews')
        ->name('events.review.update');
    Route::delete('/events/{event}/review', [ReviewController::class, 'destroy'])
        ->middleware('throttle:reviews')
        ->name('events.review.destroy');
});

Route::middleware(['auth', 'verified'])
    ->prefix('team')
    ->name('team.')
    ->controller(TeamController::class)
    ->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->middleware('throttle:team')->name('store');
        Route::delete('/{teamMember}', 'destroy')->middleware('throttle:team')->name('destroy');
    });

Route::middleware(['auth', 'verified', 'throttle:team'])
    ->prefix('team-invitations/{teamMember}')
    ->name('team-invitations.')
    ->controller(TeamInvitationController::class)
    ->group(function () {
        Route::post('/accept', 'accept')->name('accept');
        Route::delete('/', 'decline')->name('decline');
    });

Route::middleware(['auth', 'verified'])
    ->prefix('api-tokens')
    ->name('api-tokens.')
    ->controller(ApiTokenController::class)
    ->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->middleware('throttle:api-tokens')->name('store');
        Route::delete('/{token}', 'destroy')->whereNumber('token')->name('destroy');
    });

Route::middleware(['auth', 'verified'])
    ->prefix('admin/accounts')
    ->name('admin.accounts.')
    ->controller(AccountController::class)
    ->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->middleware('throttle:admin-accounts')->name('store');
        Route::get('/{account}/edit', 'edit')->name('edit');
        Route::put('/{account}', 'update')->name('update');
        Route::post('/{account}/setup-link', 'sendSetupLink')
            ->middleware('throttle:admin-accounts')
            ->name('setup-link');
        Route::post('/{account}/deactivate', 'deactivate')->middleware('throttle:admin-accounts')->name('deactivate');
        Route::post('/{account}/reactivate', 'reactivate')->middleware('throttle:admin-accounts')->name('reactivate');
    });

Route::middleware(['auth', 'verified'])
    ->prefix('admin/event-submissions')
    ->name('admin.event-submissions.')
    ->controller(EventSubmissionController::class)
    ->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/{event}', 'show')->name('show');
        Route::post('/{event}/approve', 'approve')->middleware('throttle:admin-submissions')->name('approve');
        Route::post('/{event}/{submission}/reject', 'reject')
            ->middleware('throttle:admin-submissions')
            ->scopeBindings()
            ->name('reject');
    });

Route::middleware(['auth', 'verified'])
    ->prefix('manage/events')
    ->name('manage.events.')
    ->controller(ManageEventController::class)
    ->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/create', 'create')->name('create');
        Route::post('/', 'store')->middleware('throttle:manage-events')->name('store');
        Route::get('/{event}', 'show')->name('show');
        Route::get('/{event}/section', 'section')->name('section');
        Route::get('/{event}/registrations', [ManageRegistrationController::class, 'index'])->name('registrations');
        Route::get('/{event}/registrations/export', [ManageRegistrationController::class, 'export'])
            ->middleware('throttle:manage-events')
            ->name('registrations.export');
        Route::get('/{event}/attendance', [ManageAttendanceController::class, 'index'])->name('attendance');
        Route::post('/{event}/attendance-code', [ManageAttendanceController::class, 'regenerateCode'])
            ->middleware('throttle:manage-events')
            ->name('attendance-code');
        Route::post('/{event}/attendance', [ManageAttendanceController::class, 'storeWalkIn'])
            ->middleware('throttle:record-attendance')
            ->name('attendance.walk-in');
        Route::post('/{event}/registrations/{registration}/attendance', [ManageAttendanceController::class, 'store'])
            ->middleware('throttle:record-attendance')
            ->scopeBindings()
            ->name('attendance.store');
        Route::delete('/{event}/attendance/{attendance}', [ManageAttendanceController::class, 'destroy'])
            ->middleware('throttle:manage-events')
            ->scopeBindings()
            ->name('attendance.destroy');
        Route::get('/{event}/late-attendance', [ManageLateAttendanceController::class, 'index'])->name('late-attendance');
        Route::prefix('/{event}/late-attendance/{lateAttendanceSubmission}')
            ->name('late-attendance.')
            ->controller(ManageLateAttendanceController::class)
            ->scopeBindings()
            ->group(function () {
                Route::get('/proof', 'proof')->name('proof');
                Route::post('/approve', 'approve')->middleware('throttle:record-attendance')->name('approve');
                Route::post('/reject', 'reject')->middleware('throttle:record-attendance')->name('reject');
            });
        Route::get('/{event}/reviews', [ManageReviewController::class, 'index'])->name('reviews');
        Route::delete('/{event}/reviews/{review}', [ManageReviewController::class, 'destroy'])
            ->middleware('throttle:manage-events')
            ->scopeBindings()
            ->name('reviews.destroy');
        Route::get('/{event}/submissions', [ManageSubmissionController::class, 'index'])->name('submissions');
        Route::post('/{event}/submissions', [ManageSubmissionController::class, 'store'])
            ->middleware('throttle:manage-events')
            ->name('submissions.store');
        Route::delete('/{event}/submissions/{submission}', [ManageSubmissionController::class, 'destroy'])
            ->middleware('throttle:manage-events')
            ->scopeBindings()
            ->name('submissions.destroy');
        Route::post('/{event}/waitlist', [ManageWaitlistController::class, 'store'])
            ->middleware('throttle:manage-events')
            ->name('waitlist.store');
        Route::delete('/{event}/waitlist', [ManageWaitlistController::class, 'destroy'])
            ->middleware('throttle:manage-events')
            ->name('waitlist.destroy');
        Route::get('/{event}/edit', 'edit')->name('edit');
        Route::put('/{event}', 'update')->middleware('throttle:manage-events')->name('update');
        Route::post('/{event}/cancel', 'cancel')->middleware('throttle:manage-events')->name('cancel');
        Route::delete('/{event}', 'destroy')->middleware('throttle:manage-events')->name('destroy');
    });

Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth')->name('logout');
