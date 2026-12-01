<?php

namespace App\Models;

use App\Enums\McpTransport;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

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

    /**
     * The server name becomes part of the tool name exposed to the AI
     * model ("server__tool"), so it must be a lowercase slug. OpenAI-
     * compatible providers reject tool names outside [a-zA-Z0-9_-].
     */
    protected static function booted(): void
    {
        static::creating(function (McpServer $server): void {
            $server->assertValidName();
        });

        static::updating(function (McpServer $server): void {
            $server->assertValidName();
        });
    }

    public function assertValidName(): void
    {
        if (! preg_match('/^[a-z0-9]+(-[a-z0-9]+)*$/', $this->name)) {
            throw new InvalidArgumentException(sprintf(
                'The MCP server name "%s" must be a lowercase slug (letters, numbers, hyphens).',
                $this->name,
            ));
        }
    }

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
