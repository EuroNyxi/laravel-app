<?php

/**
 * Minimal reference MCP server used by the test suite. It is started over
 * the stdio transport by the McpManager through the official MCP SDK.
 */

require __DIR__.'/../../../vendor/autoload.php';

use Mcp\Server\Exception\ToolCallException;
use Mcp\Server\Server;
use Mcp\Server\Transport\StdioTransport;

exit(Server::builder()
    ->setServerInfo('EuroNyxi Reference Server', '1.0.0')
    ->addTool(
        handler: fn (int $a, int $b): int => $a + $b,
        name: 'add',
        description: 'Adds two integers.'
    )
    ->addTool(
        handler: fn (string $text): string => strtoupper($text),
        name: 'shout',
        description: 'Returns the text in upper case.'
    )
    ->addTool(
        handler: fn (): string => throw new ToolCallException('This tool always fails.'),
        name: 'fail',
        description: 'Always fails with a tool error.'
    )
    ->build()
    ->run(new StdioTransport()));
