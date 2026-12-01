<?php

namespace App\Mcp;

use App\Enums\McpTransport;
use App\Exceptions\McpConnectionException;
use App\Models\McpServer;
use Mcp\Client\Client;
use Mcp\Client\Transport\HttpTransport;
use Mcp\Client\Transport\StdioTransport;
use Mcp\Schema\Content\TextContent;
use Throwable;

class McpManager
{
    private const INIT_TIMEOUT_SECONDS = 10;

    private const REQUEST_TIMEOUT_SECONDS = 120;

    /**
     * Tools exposed to the model use the form "server__tool" so that tool
     * names of different servers cannot collide.
     */
    public function exposedToolName(McpServer $server, string $toolName): string
    {
        return $server->name.'__'.$toolName;
    }

    /**
     * List the tools a server offers, normalized for internal use.
     *
     * @return array<int, McpTool>
     *
     * @throws McpConnectionException when the server cannot be reached.
     */
    public function listTools(McpServer $server): array
    {
        return $this->withClient($server, function (Client $client) use ($server): array {
            $tools = [];

            foreach ($client->listTools()->tools as $tool) {
                $tools[] = new McpTool(
                    server: $server->name,
                    name: $tool->name,
                    exposedName: $this->exposedToolName($server, $tool->name),
                    description: $tool->description ?? sprintf('Tool "%s" of MCP server "%s".', $tool->name, $server->name),
                    inputSchema: $tool->inputSchema,
                );
            }

            return $tools;
        });
    }

    /**
     * Call a tool on the server and return its textual content.
     *
     * @param  array<string, mixed>  $arguments
     *
     * @throws McpConnectionException when the server cannot be reached or the tool reports an error.
     */
    public function callTool(McpServer $server, string $toolName, array $arguments): string
    {
        return $this->withClient($server, function (Client $client) use ($toolName, $arguments): string {
            $result = $client->callTool(name: $toolName, arguments: $arguments);

            $text = [];

            foreach ($result->content as $content) {
                if ($content instanceof TextContent) {
                    $text[] = $content->text;
                }
            }

            $output = implode("\n", $text);

            if ($result->isError) {
                throw new McpConnectionException(sprintf(
                    'The MCP tool "%s" reported an error: %s',
                    $toolName,
                    $output,
                ));
            }

            return $output;
        });
    }

    /**
     * Open a connection, run the callback, and always disconnect again.
     *
     * @template TReturn
     *
     * @param  callable(Client): TReturn  $callback
     * @return TReturn
     *
     * @throws McpConnectionException
     */
    private function withClient(McpServer $server, callable $callback): mixed
    {
        $client = Client::builder()
            ->setClientInfo('EuroNyxi', '0.1.0')
            ->setInitTimeout(self::INIT_TIMEOUT_SECONDS)
            ->setRequestTimeout(self::REQUEST_TIMEOUT_SECONDS)
            ->build();

        try {
            $client->connect($this->buildTransport($server));
        } catch (Throwable $exception) {
            throw new McpConnectionException(
                sprintf('Could not connect to MCP server "%s": %s', $server->name, $exception->getMessage()),
                previous: $exception,
            );
        }

        try {
            return $callback($client);
        } catch (McpConnectionException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            throw new McpConnectionException(
                sprintf('Communication with MCP server "%s" failed: %s', $server->name, $exception->getMessage()),
                previous: $exception,
            );
        } finally {
            $client->disconnect();
        }
    }

    private function buildTransport(McpServer $server): StdioTransport|HttpTransport
    {
        if ($server->transport === McpTransport::Stdio) {
            return new StdioTransport(
                command: (string) $server->command,
                args: $server->arguments ?? [],
                env: [...getenv(), ...($server->env ?? [])],
            );
        }

        return new HttpTransport(
            endpoint: (string) $server->url,
            headers: $server->headers ?? [],
        );
    }
}
