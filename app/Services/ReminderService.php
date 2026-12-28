<?php

namespace App\Services;

use App\Models\Registration;
use App\Notifications\EventReminder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Sends the automatic reminders. The scheduler runs it every minute.
 */
class ReminderService
{
    /**
     * Remind registered participants about 24 hours and 1 hour before an event starts.
     *
     * The first reminder is also sent late, for example when the scheduler was off, until 1 hour before the start.
     *
     * @return int the number of sent reminders
     */
    public function remindParticipants(): int
    {
        return $this->remind('reminded_24h_at', hoursBefore: 24, untilHoursBefore: 1)
            + $this->remind('reminded_1h_at', hoursBefore: 1, untilHoursBefore: 0);
    }

    /**
     * Send one kind of reminder to everyone who should have it and does not have it yet.
     */
    private function remind(string $column, int $hoursBefore, int $untilHoursBefore): int
    {
        $sent = 0;

        Registration::query()
            ->where('status', 'registered')
            ->whereNull($column)
            ->whereHas('event', fn (Builder $query) => $query
                ->whereNotNull('approved_at')
                ->whereNull('cancelled_at')
                ->where('starts_at', '>', now()->addHours($untilHoursBefore))
                ->where('starts_at', '<=', now()->addHours($hoursBefore))
                // Someone who registered after this moment just got an email with the same information.
                ->whereRaw('registrations.created_at <= date_sub(events.starts_at, interval ? hour)', [$hoursBefore]))
            ->with(['event', 'user'])
            ->chunkById(200, function ($registrations) use ($column, &$sent): void {
                foreach ($registrations as $registration) {
                    // One failure must not stop the other reminders. It is tried again a minute later.
                    $sent += rescue(fn (): int => $this->remindOnce($registration, $column), 0);
                }
            });

        return $sent;
    }

    /**
     * Mark the reminder as sent and send it, both or neither, so nobody gets it twice.
     */
    private function remindOnce(Registration $registration, string $column): int
    {
        return DB::transaction(function () use ($registration, $column): int {
            // The participant may have cancelled, or another run may have sent it, since the list was read.
            $claimed = Registration::whereKey($registration->id)
                ->where('status', 'registered')
                ->whereNull($column)
                ->update([$column => now()]);

            if ($claimed === 1) {
                $registration->user->notify(new EventReminder($registration->event, $this->when($registration, $column)));
            }

            return $claimed;
        });
    }

    /**
     * Say when the event starts, also right when the reminder is late.
     */
    private function when(Registration $registration, string $column): string
    {
        $startsAt = $registration->event->starts_at;

        if ($column === 'reminded_24h_at') {
            return $startsAt->isSameDay(now()) ? 'hari ini' : 'besok';
        }

        $minutes = (int) ceil(now()->diffInMinutes($startsAt));

        // The scheduler checks once a minute, so 59 minutes still counts as an hour.
        return $minutes >= 59 ? '1 jam lagi' : "{$minutes} menit lagi";
    }
}
