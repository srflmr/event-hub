<?php

namespace App\Services;

use App\Exceptions\AttendanceRefused;
use App\Models\Attendance;
use App\Models\Event;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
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
    public function recordWithCode(User $user, Event $event, string $input): Attendance
    {
        $code = strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $input));

        return DB::transaction(function () use ($user, $event, $code): Attendance {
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

            if ($registration->findAttendance() !== null) {
                throw $this->alreadyAttended();
            }

            if ($code === '' || ! hash_equals($event->attendance_code, $code)) {
                throw new AttendanceRefused('wrong_code', 'Kode hadir salah.');
            }

            $attendance = new Attendance(['event_id' => $event->id, 'user_id' => $user->id]);
            $attendance->forceFill(['source' => 'code', 'attended_at' => now()]);

            // The unique index stops a second attendance recorded at the same moment.
            try {
                $attendance->save();
            } catch (UniqueConstraintViolationException) {
                throw $this->alreadyAttended();
            }

            return $attendance;
        });
    }

    private function alreadyAttended(): AttendanceRefused
    {
        return new AttendanceRefused('already_attended', 'Kehadiran Anda sudah tercatat.');
    }
}
