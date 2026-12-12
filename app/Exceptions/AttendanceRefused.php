<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * An attendance rule refused the code.
 *
 * The message is written for the user. The reason is a stable key for code:
 * not_registered, not_ongoing, no_code, already_attended or wrong_code.
 */
class AttendanceRefused extends RuntimeException
{
    public function __construct(public readonly string $reason, string $message)
    {
        parent::__construct($message);
    }
}
