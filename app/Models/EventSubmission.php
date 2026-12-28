<?php

namespace App\Models;

use Database\Factories\EventSubmissionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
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
     * Get the kind of submission as shown in the interface.
     */
    protected function typeLabel(): Attribute
    {
        return Attribute::make(
            get: fn (): ?string => match ($this->type) {
                'create' => 'Kegiatan baru',
                'update' => 'Perubahan',
                'cancel' => 'Pembatalan',
                'delete' => 'Penghapusan',
                default => null,
            },
        );
    }

    /**
     * Get the reason behind the status, or null when the status says enough.
     */
    public function explanation(): ?string
    {
        return match ($this->status) {
            'rejected' => 'Catatan admin: '.$this->admin_note,
            'superseded' => $this->decided_by === null
                ? 'Semua isian diubah oleh pengajuan yang lebih baru.'
                : 'Semua isian diubah oleh admin.',
            'expired' => $this->type === 'create' ? 'Waktu mulai kegiatan sudah lewat.' : ($this->event->cancelled_at !== null && $this->decided_at->gte($this->event->cancelled_at)
                ? 'Kegiatan dibatalkan.'
                : 'Kegiatan sudah dimulai.'),
            default => null,
        };
    }

    /**
     * Get a fingerprint of what the admin reviews. It changes when the submission changes,
     * or the event itself while it is not published yet.
     */
    public function version(): string
    {
        // Inside a model, $this->changes is a property of Eloquent itself and not the column.
        return hash('sha256', json_encode([
            $this->getAttribute('changes'),
            $this->type === 'create' ? $this->event->only($this->event->getFillable()) : null,
        ]));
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
