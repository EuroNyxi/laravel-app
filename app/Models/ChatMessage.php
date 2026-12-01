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
        'agent_configuration_id',
        'role',
        'content',
    ];

    protected $casts = [
        'role' => ChatRole::class,
    ];

    public function agentConfiguration(): BelongsTo
    {
        return $this->belongsTo(AgentConfiguration::class);
    }
}
