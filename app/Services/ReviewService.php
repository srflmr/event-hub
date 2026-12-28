<?php

namespace App\Services;

use App\Exceptions\ReviewRefused;
use App\Models\Attendance;
use App\Models\Event;
use App\Models\Review;
use App\Models\User;
use App\Notifications\ReviewReceived;
use App\Support\IndonesianDate;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;

/**
 * The rules for sending, changing and deleting a review as the reviewer.
 */
class ReviewService
{
    /**
     * Save the review of someone who attended the event, and tell the organizer and its team.
     *
     * @param  array{rating: int, comment: ?string, is_anonymous: bool}  $data
     *
     * @throws ReviewRefused
     */
    public function create(User $user, Event $event, array $data): Review
    {
        return DB::transaction(function () use ($user, $event, $data): Review {
            $attendance = $this->lockAttendance($user, $event);

            if ($attendance->review()->exists()) {
                throw new ReviewRefused('already_reviewed', 'Anda sudah mengirim ulasan untuk kegiatan ini.');
            }

            $review = $attendance->review()->create($data);

            // When sending the message fails, the review stays saved and the error is reported.
            DB::afterCommit(fn () => rescue(fn () => Notification::send(
                // A team member who reviews their own event needs no message about it.
                $event->organizerAccounts()->reject(fn (User $account): bool => $account->is($user)),
                // An anonymous reviewer is left out here, so the queue and the inbox never hold the name.
                new ReviewReceived($event, $review->is_anonymous ? null : $user->name),
            )));

            return $review;
        });
    }

    /**
     * Change the review of the user.
     *
     * @param  array{rating: int, comment: ?string, is_anonymous: bool}  $data
     *
     * @throws ReviewRefused
     */
    public function update(User $user, Event $event, array $data): Review
    {
        return DB::transaction(function () use ($user, $event, $data): Review {
            $review = $this->findOwn($user, $event);
            $review->update($data);

            return $review;
        });
    }

    /**
     * Delete the review of the user, who can send a new one while the review period lasts.
     *
     * @throws ReviewRefused
     */
    public function delete(User $user, Event $event): void
    {
        DB::transaction(function () use ($user, $event): void {
            $this->findOwn($user, $event)->delete();
        });
    }

    /**
     * @throws ReviewRefused
     */
    private function findOwn(User $user, Event $event): Review
    {
        return $this->lockAttendance($user, $event)->review()->first()
            ?? throw new ReviewRefused('not_reviewed', 'Anda belum mengirim ulasan untuk kegiatan ini.');
    }

    /**
     * Get the attendance of the user when reviews are open.
     *
     * The lock lets two requests of one reviewer run one after the other. Cancelling the attendance waits for it too.
     *
     * @throws ReviewRefused
     */
    private function lockAttendance(User $user, Event $event): Attendance
    {
        if ($event->cancelled_at !== null) {
            throw new ReviewRefused('cancelled', 'Kegiatan ini dibatalkan oleh penyelenggara.');
        }

        // With or without a registration.
        $attendance = $event->attendances()->whereBelongsTo($user)->lockForUpdate()->first();

        if ($attendance === null) {
            throw new ReviewRefused('not_attended', 'Ulasan hanya bisa dikirim oleh peserta yang tercatat hadir.');
        }

        Gate::forUser($user)->authorize('create', [Review::class, $attendance]);

        if ($event->reviewPeriodNotStarted()) {
            throw new ReviewRefused('not_started', 'Ulasan bisa dikirim mulai '.IndonesianDate::longWithTime($event->review_opens_at).'.');
        }

        if ($event->reviewPeriodEnded()) {
            throw new ReviewRefused('ended', 'Masa ulasan sudah berakhir.');
        }

        return $attendance;
    }
}
