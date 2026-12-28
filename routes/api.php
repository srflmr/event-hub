<?php

use App\Http\Controllers\Api\V1\EventController;
use App\Http\Middleware\EnsureEventIsPublished;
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
    });
