<?php

namespace App\Models;

use Database\Factories\LateAttendanceSubmissionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['registration_id', 'proof_path', 'decision_note'])]
class LateAttendanceSubmission extends Model
{
    /** @use HasFactory<LateAttendanceSubmissionFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'decided_at' => 'datetime',
        ];
    }

    /**
     * Get the label of a status with its tone.
     *
     * @return array{text: string, tone: string}
     */
    public static function statusLabel(string $status): array
    {
        return match ($status) {
            'pending' => ['text' => 'Menunggu keputusan', 'tone' => 'warning'],
            'approved' => ['text' => 'Disetujui', 'tone' => 'success'],
            'rejected' => ['text' => 'Ditolak', 'tone' => 'error'],
            'expired' => ['text' => 'Tidak diproses', 'tone' => 'neutral'],
        };
    }

    /**
     * Get the registration the submission is for.
     *
     * @return BelongsTo<Registration, $this>
     */
    public function registration(): BelongsTo
    {
        return $this->belongsTo(Registration::class);
    }

    /**
     * Get the account that approved or rejected the submission, or null.
     *
     * @return BelongsTo<User, $this>
     */
    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }
}
