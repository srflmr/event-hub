<?php

namespace App\Services;

use App\Exceptions\AttendanceRefused;
use App\Models\Event;
use App\Models\Registration;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * The rules for recording attendance with the attendance code.
 */
class AttendanceService
{
    /**
     * Record attendance for a registered participant using the attendance code.
     *
     * @throws AttendanceRefused
     */
    public function recordWithCode(User $user, Event $event, string $input): Registration
    {
        $code = strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $input));

        return DB::transaction(function () use ($user, $event, $code): Registration {
            // Load a fresh copy of the event inside the transaction so a code replaced a moment ago is respected.
            $event = Event::query()->findOrFail($event->id);
            $registration = $event->registrations()->whereBelongsTo($user)->lockForUpdate()->first();

            if ($registration === null || $registration->status !== 'registered') {
                throw new AttendanceRefused('not_registered', 'Anda belum terdaftar di kegiatan ini.');
            }

            if ($event->status !== 'ongoing') {
                throw new AttendanceRefused('not_ongoing', 'Kode hadir hanya bisa dimasukkan selama kegiatan berlangsung.');
            }

            if ($event->attendance_code === null) {
                throw new AttendanceRefused('no_code', 'Panitia belum membuat kode hadir.');
            }

            if ($registration->attended_at !== null) {
                throw new AttendanceRefused('already_attended', 'Kehadiran Anda sudah tercatat.');
            }

            if ($code === '' || ! hash_equals($event->attendance_code, $code)) {
                throw new AttendanceRefused('wrong_code', 'Kode hadir salah.');
            }

            $registration->forceFill(['attended_at' => now()])->save();

            return $registration;
        });
    }
}
