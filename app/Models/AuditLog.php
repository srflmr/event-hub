<?php

namespace App\Models;

use Database\Factories\AuditLogFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

#[Fillable(['action', 'subject_type', 'subject_id', 'details', 'channel'])]
class AuditLog extends Model
{
    /** @use HasFactory<AuditLogFactory> */
    use HasFactory;

    /**
     * An entry is never changed, so the table has no updated_at.
     */
    public const UPDATED_AT = null;

    /**
     * Refuse to change or delete an entry, so the log stays a reliable record.
     */
    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('An audit log entry cannot be changed.'));
        static::deleting(fn () => throw new LogicException('An audit log entry cannot be deleted.'));
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'details' => 'array',
        ];
    }

    /**
     * Get the account that did the action, or null once it is deleted.
     *
     * @return BelongsTo<User, $this>
     */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
