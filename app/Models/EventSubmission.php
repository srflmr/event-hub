<?php

namespace App\Models;

use Database\Factories\EventSubmissionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['event_id', 'type', 'changes', 'admin_note'])]
class EventSubmission extends Model
{
    /** @use HasFactory<EventSubmissionFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'changes' => 'array',
            'decided_at' => 'datetime',
        ];
    }

    /**
     * Get the label and tone of a submission status.
     *
     * @return array{text: string, tone: string}
     */
    public static function statusLabel(string $status): array
    {
        return match ($status) {
            'pending' => ['text' => 'Menunggu persetujuan', 'tone' => 'warning'],
            'approved' => ['text' => 'Disetujui', 'tone' => 'success'],
            'rejected' => ['text' => 'Ditolak', 'tone' => 'error'],
            'withdrawn' => ['text' => 'Ditarik', 'tone' => 'neutral'],
            'expired', 'superseded' => ['text' => 'Tidak diproses', 'tone' => 'neutral'],
        };
    }

    /**
     * Get the event the submission is about.
     *
     * @return BelongsTo<Event, $this>
     */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    /**
     * Get the account that made the submission, or null once it is deleted.
     *
     * @return BelongsTo<User, $this>
     */
    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    /**
     * Get the admin who approved or rejected the submission, or null.
     *
     * @return BelongsTo<User, $this>
     */
    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }
}
