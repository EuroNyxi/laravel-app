<?php

namespace App\Models;

use App\Enums\ChatRole;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ChatMessage extends Model
{
    use HasFactory, HasUuids;

    protected $fillable = [
        'chat_id',
        'role',
        'content',
        'seq',
    ];

    protected $casts = [
        'role' => ChatRole::class,
    ];

    /**
     * Message order must be deterministic even when the user and the assistant
     * message are persisted within the same second (created_at has second
     * precision), so a per-chat sequence number is assigned automatically.
     */
    protected static function booted(): void
    {
        static::creating(function (ChatMessage $message): void {
            if ($message->seq === null) {
                $message->seq = (int) self::where('chat_id', $message->chat_id)->max('seq') + 1;
            }
        });
    }

    public function chat(): BelongsTo
    {
        return $this->belongsTo(Chat::class);
    }
}
