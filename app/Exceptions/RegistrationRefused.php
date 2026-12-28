<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * A registration rule refused the action.
 *
 * The message is written for the user. The reason is a stable key for code:
 * cancelled, already_registered, already_waitlisted, already_attended, closed, not_participant, unverified,
 * not_eligible, full, waitlist_available, conflict, not_registered, not_waitlisted or too_late.
 */
class RegistrationRefused extends RuntimeException
{
    public function __construct(public readonly string $reason, string $message)
    {
        parent::__construct($message);
    }
}
