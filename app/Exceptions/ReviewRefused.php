<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * A review rule refused the action.
 *
 * The message is written for the user. The reason is a stable key for code:
 * cancelled, not_attended, not_started, ended, already_reviewed or not_reviewed.
 */
class ReviewRefused extends RuntimeException
{
    public function __construct(public readonly string $reason, string $message)
    {
        parent::__construct($message);
    }
}
