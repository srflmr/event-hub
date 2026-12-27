<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * A registration rule refused the action.
 *
 * The message is written for the user. The reason is a stable key for code:
 * cancelled, already_registered, closed, not_participant, unverified,
 * not_eligible, full, conflict, not_registered or too_late.
 */
class RegistrationRefused extends RuntimeException
{
    public function __construct(public readonly string $reason, string $message)
    {
        parent::__construct($message);
    }
}
