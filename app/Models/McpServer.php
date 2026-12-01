<?php

namespace App\Models;

use App\Enums\McpTransport;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class McpServer extends Model
{
    use HasUuids;

    protected $fillable = [
        'name',
        'transport',
        'command',
        'arguments',
        'url',
        'headers',
        'env',
        'is_enabled',
    ];

    protected function casts(): array
    {
        return [
            'transport' => McpTransport::class,
            'arguments' => 'array',
            'headers' => 'array',
            'env' => 'array',
            'is_enabled' => 'boolean',
        ];
    }
}
