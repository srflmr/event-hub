<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * An attendance rule refused the action.
 *
 * The message is written for the user. The reason is a stable key for code:
 * not_registered, not_ongoing, no_code, already_attended, wrong_code, no_account,
 * registered, reviewed, already_submitted, late_closed, not_finished or already_decided.
 */
class AttendanceRefused extends RuntimeException
{
    public function __construct(public readonly string $reason, string $message)
    {
        parent::__construct($message);
    }
}
