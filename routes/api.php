<?php

use App\Http\Controllers\Api\V1\EventController;
use App\Http\Controllers\Api\V1\RegistrationController;
use App\Http\Controllers\Api\V1\ReviewController;
use App\Http\Controllers\Api\V1\WaitlistController;
use App\Http\Middleware\EnsureEventIsPublished;
use App\Http\Middleware\EnsureTokenScope;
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
    });
