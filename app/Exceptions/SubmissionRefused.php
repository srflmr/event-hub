<?php

namespace App\Exceptions;

use Illuminate\Validation\ValidationException;

/**
 * A rule for deciding on an event submission refused the decision.
 *
 * The message is written for the admin. The reason is a stable key for code: not_waiting, already_started,
 * version_changed, not_only_changes, outdated, invalid, already_cancelled or has_registrations.
 */
class SubmissionRefused extends ValidationException
{
    public string $reason;

    public static function because(string $reason, string $message): self
    {
        $refusal = self::withMessages(['submissions' => $message]);
        $refusal->reason = $reason;

        return $refusal;
    }
}
