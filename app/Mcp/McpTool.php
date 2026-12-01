<?php

namespace App\Mcp;

final class McpTool
{
    /**
     * @param  array<string, mixed>  $inputSchema
     */
    public function __construct(
        public readonly string $server,
        public readonly string $name,
        public readonly string $exposedName,
        public readonly string $description,
        public readonly array $inputSchema,
    ) {}
}
