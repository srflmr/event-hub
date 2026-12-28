<?php

use App\Services\AttendanceService;
use App\Services\EventSubmissionService;
use App\Services\RegistrationService;
use App\Services\ReminderService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('event-submissions:close-started', function (EventSubmissionService $service) {
    $this->info('Events with closed submissions: '.$service->closeStarted());
})->purpose('Close the waiting submissions of events that have started')->everyMinute()->withoutOverlapping();

Artisan::command('waitlists:empty-expired', function (RegistrationService $service) {
    $this->info('Emptied waitlists: '.$service->emptyExpiredWaitlists());
})->purpose('Empty the waitlists of events whose registration has closed')->everyMinute()->withoutOverlapping();

Artisan::command('late-attendance:close-expired', function (AttendanceService $service) {
    $this->info('Closed late attendance submissions: '.$service->closeExpiredLate());
})->purpose('Close the late attendance submissions nobody decided on before the review period ended')->everyMinute()->withoutOverlapping();

Schedule::command('sanctum:prune-expired --hours=24')->hourly();

Artisan::command('reminders:send', function (ReminderService $service) {
    $this->info('Event reminders: '.$service->remindParticipants());
    $this->info('Late attendance reminders: '.$service->remindManagers());
})->purpose('Send the reminders that are due')->everyMinute()->withoutOverlapping();
