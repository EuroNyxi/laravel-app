<?php

namespace App\Services;

use App\Enums\ChatRole;
use App\Exceptions\AiProviderException;
use App\Exceptions\McpConnectionException;
use App\Mcp\McpManager;
use App\Models\AgentConfiguration;
use App\Models\AIModel;
use App\Models\ApiKey;
use App\Models\McpServer;
use App\Models\User;
use App\Sandbox\SandboxManager;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

class AiChatService
{
    /**
     * Maximum number of history messages sent to the provider in one request.
     */
    private const MAX_HISTORY_MESSAGES = 40;

    /**
     * Maximum number of provider round trips (tool call followed by a
     * completion) before the tool loop gives up.
     */
    private const MAX_TOOL_ROUNDS = 5;

    public function __construct(
        private readonly McpManager $mcpManager,
        private readonly SandboxManager $sandboxManager,
    ) {}

    /**
     * Build the OpenAI-compatible message payload from the agent's chat history.
     *
     * @param  array<int, array{role: string, content: string}>  $history
     * @return array<int, array{role: string, content: string}>
     */
    public function buildMessages(AgentConfiguration $agentConfiguration, array $history): array
    {
        $messages = [];

        $description = data_get($agentConfiguration->configuration, 'description');

        if (is_string($description) && $description !== '') {
            $messages[] = ['role' => 'system', 'content' => $description];
        }

        foreach (array_slice($history, -self::MAX_HISTORY_MESSAGES) as $entry) {
            $messages[] = [
                'role' => (string) $entry['role'],
                'content' => (string) $entry['content'],
            ];
        }

        return $messages;
    }

    /**
     * Request a completion from the agent's default model and yield content
     * deltas as they arrive.
     *
     * When tools are available (MCP servers, sandbox shell), the request
     * runs through a tool loop instead: the model may request tool calls,
     * which are executed and fed back, until the model produces a final
     * answer. The final answer is yielded as one delta.
     *
     * @param  array<int, array{role: string, content: string}>  $messages
     * @return \Generator<int, string>
     *
     * @throws AiProviderException when no model or API key is configured, or the provider request fails.
     */
    public function streamCompletion(AgentConfiguration $agentConfiguration, User $user, array $messages): \Generator
    {
        $model = $this->resolveModel($agentConfiguration);
        $apiKey = $this->resolveApiKey($user);

        $tools = $this->collectTools($agentConfiguration);

        if ($tools !== []) {
            yield from $this->completeWithTools($agentConfiguration, $model, $apiKey, $messages, $tools);

            return;
        }

        yield from $this->streamResponse($model, $apiKey, $messages);
    }

    /**
     * Collect the tool definitions available to this agent: the tools of
     * all enabled MCP servers, plus the sandbox shell tool if the agent
     * is allowed to use it. Unreachable servers are skipped; their tools
     * are simply unavailable for this request.
     *
     * @return array<int, array{type: string, function: array{name: string, description: string, parameters: array<string, mixed>}}>
     */
    public function collectTools(AgentConfiguration $agentConfiguration): array
    {
        $tools = [];

        foreach (McpServer::query()->where('is_enabled', true)->orderBy('name')->get() as $server) {
            try {
                foreach ($this->mcpManager->listTools($server) as $tool) {
                    $tools[] = [
                        'type' => 'function',
                        'function' => [
                            'name' => $tool->exposedName,
                            'description' => $tool->description,
                            'parameters' => $tool->inputSchema,
                        ],
                    ];
                }
            } catch (McpConnectionException) {
                continue;
            }
        }

        if ($this->sandboxManager->shellEnabledFor($agentConfiguration)) {
            $tools[] = $this->shellToolDefinition();
        }

        return $tools;
    }

    /**
     * @return array{type: string, function: array{name: string, description: string, parameters: array<string, mixed>}}
     */
    private function shellToolDefinition(): array
    {
        return [
            'type' => 'function',
            'function' => [
                'name' => 'shell',
                'description' => 'Run a shell command in the agent\'s isolated Linux sandbox. '
                    .'The command runs in an ephemeral container without network access, '
                    .'with a read-only root filesystem and /workspace as the persistent '
                    .'working directory. stdout and stderr are returned.',
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'command' => [
                            'type' => 'string',
                            'description' => 'The shell command to execute.',
                        ],
                    ],
                    'required' => ['command'],
                ],
            ],
        ];
    }

    /**
     * Run the agent loop with tools: send the conversation with the
     * available tools, execute the tool calls the model requests, feed the
     * results back, and repeat until the model answers without tool calls
     * or the round limit is reached.
     *
     * @param  array<int, array{role: string, content: string}>  $messages
     * @param  array<int, array<string, mixed>>  $tools
     * @return \Generator<int, string>
     */
    private function completeWithTools(AgentConfiguration $agentConfiguration, AIModel $model, ApiKey $apiKey, array $messages, array $tools): \Generator
    {
        $conversation = $messages;

        for ($round = 0; $round < self::MAX_TOOL_ROUNDS; $round++) {
            $payload = $this->requestCompletion($model, $apiKey, $conversation, $tools);

            $message = data_get($payload, 'choices.0.message');

            if (! is_array($message)) {
                throw new AiProviderException(__('The AI provider returned an unexpected response.'));
            }

            $toolCalls = is_array($message['tool_calls'] ?? null) ? $message['tool_calls'] : [];

            if ($toolCalls === []) {
                $content = (string) ($message['content'] ?? '');

                if ($content !== '') {
                    yield $content;
                }

                return;
            }

            $conversation[] = [
                'role' => 'assistant',
                'content' => (string) ($message['content'] ?? ''),
                'tool_calls' => $toolCalls,
            ];

            foreach ($toolCalls as $toolCall) {
                $conversation[] = $this->executeToolCall($agentConfiguration, $toolCall);
            }
        }

        throw new AiProviderException(__('The AI model exceeded the maximum number of tool calls for one message.'));
    }

    /**
     * Request a non-streamed completion including the available tools.
     *
     * @param  array<int, array<string, mixed>>  $messages
     * @param  array<int, array<string, mixed>>  $tools
     * @return array<string, mixed>
     *
     * @throws AiProviderException
     */
    private function requestCompletion(AIModel $model, ApiKey $apiKey, array $messages, array $tools): array
    {
        try {
            $response = Http::withToken($apiKey->key)
                ->acceptJson()
                ->withOptions(['timeout' => 120])
                ->post($model->api_endpoint, [
                    'model' => $model->name,
                    'messages' => $messages,
                    'tools' => $tools,
                    'tool_choice' => 'auto',
                ]);
        } catch (ConnectionException $exception) {
            throw new AiProviderException(
                __('The AI provider could not be reached. Please try again later.'),
                previous: $exception,
            );
        }

        if ($response->failed()) {
            throw new AiProviderException($this->translateStatus($response->status()));
        }

        $payload = $response->json();

        if (! is_array($payload)) {
            throw new AiProviderException(__('The AI provider returned an unexpected response.'));
        }

        return $payload;
    }

    /**
     * Execute one tool call requested by the model and build the message
     * that feeds the result back to the model. Tool failures are reported
     * to the model instead of failing the whole request, so the model can
     * react to them.
     *
     * @param  array<string, mixed>  $toolCall
     * @return array{role: string, tool_call_id: string, content: string}
     */
    private function executeToolCall(AgentConfiguration $agentConfiguration, array $toolCall): array
    {
        $callId = (string) ($toolCall['id'] ?? '');
        $name = (string) data_get($toolCall, 'function.name', '');
        $arguments = json_decode((string) data_get($toolCall, 'function.arguments', '{}'), true);
        $arguments = is_array($arguments) ? $arguments : [];

        if ($name === 'shell') {
            return $this->executeShellToolCall($agentConfiguration, $callId, $arguments);
        }

        if (! str_contains($name, '__')) {
            return $this->toolResult($callId, sprintf('Unknown tool "%s".', $name));
        }

        [$serverName, $toolName] = explode('__', $name, 2);

        $server = McpServer::query()
            ->where('is_enabled', true)
            ->where('name', $serverName)
            ->first();

        if ($server === null) {
            return $this->toolResult($callId, sprintf('No enabled MCP server named "%s".', $serverName));
        }

        try {
            return $this->toolResult($callId, $this->mcpManager->callTool($server, $toolName, $arguments));
        } catch (McpConnectionException $exception) {
            return $this->toolResult($callId, $exception->getMessage());
        }
    }

    /**
     * Execute a sandboxed shell command and report the result back to the
     * model. Timeouts and non-zero exit codes are reported as text so the
     * model can react to them.
     *
     * @param  array<string, mixed>  $arguments
     * @return array{role: string, tool_call_id: string, content: string}
     */
    private function executeShellToolCall(AgentConfiguration $agentConfiguration, string $callId, array $arguments): array
    {
        if (! $this->sandboxManager->shellEnabledFor($agentConfiguration)) {
            return $this->toolResult($callId, 'Shell execution is not enabled for this agent.');
        }

        $command = (string) ($arguments['command'] ?? '');

        if (trim($command) === '') {
            return $this->toolResult($callId, 'No command was given.');
        }

        $result = $this->sandboxManager->execute($agentConfiguration, $command);

        if ($result->timedOut) {
            return $this->toolResult($callId, sprintf(
                "The command timed out after %d seconds and was killed.\n\nExit code: %d\n\n%s",
                (int) config('sandbox.timeout_seconds'),
                $result->exitCode,
                $result->output,
            ));
        }

        return $this->toolResult($callId, sprintf(
            "The command finished with exit code %d.\n\n%s",
            $result->exitCode,
            $result->output,
        ));
    }

    /**
     * @return array{role: string, tool_call_id: string, content: string}
     */
    private function toolResult(string $callId, string $content): array
    {
        return ['role' => 'tool', 'tool_call_id' => $callId, 'content' => $content];
    }

    /**
     * Request a streamed completion without tools from the provider and
     * yield content deltas as they arrive (OpenAI-compatible SSE format).
     *
     * @param  array<int, array{role: string, content: string}>  $messages
     * @return \Generator<int, string>
     */
    private function streamResponse(AIModel $model, ApiKey $apiKey, array $messages): \Generator
    {
        try {
            $response = Http::withToken($apiKey->key)
                ->acceptJson()
                ->withOptions(['stream' => true, 'timeout' => 120])
                ->post($model->api_endpoint, [
                    'model' => $model->name,
                    'messages' => $messages,
                    'stream' => true,
                ]);
        } catch (ConnectionException $exception) {
            throw new AiProviderException(
                __('The AI provider could not be reached. Please try again later.'),
                previous: $exception,
            );
        }

        if ($response->failed()) {
            throw new AiProviderException($this->translateStatus($response->status()));
        }

        $body = $response->toPsrResponse()->getBody();
        $buffer = '';

        while (! $body->eof()) {
            $buffer .= $body->read(512);

            while (str_contains($buffer, "\n")) {
                [$line, $buffer] = explode("\n", $buffer, 2);
                $line = rtrim($line, "\r");

                if (! str_starts_with($line, 'data:')) {
                    continue;
                }

                $payload = trim(substr($line, strlen('data:')));

                if ($payload === '' || $payload === '[DONE]') {
                    continue;
                }

                $delta = data_get(json_decode($payload, true), 'choices.0.delta.content');

                if (is_string($delta) && $delta !== '') {
                    yield $delta;
                }
            }
        }
    }

    private function resolveModel(AgentConfiguration $agentConfiguration): AIModel
    {
        $model = $agentConfiguration->aiModels()
            ->wherePivot('is_default', true)
            ->first()
            ?? $agentConfiguration->aiModels()->first();

        if ($model === null) {
            throw new AiProviderException(__('No AI model is configured for this agent.'));
        }

        return $model;
    }

    private function resolveApiKey(User $user): ApiKey
    {
        $apiKey = $user->apiKeys()
            ->where('is_active', true)
            ->orderByDesc('created_at')
            ->first();

        if ($apiKey === null) {
            throw new AiProviderException(__('No active API key found. Please complete the onboarding first.'));
        }

        return $apiKey;
    }

    private function translateStatus(int $status): string
    {
        return match (true) {
            $status === 401 || $status === 403 => __('The AI provider rejected the API key.'),
            $status === 429 => __('The AI provider rate limit was exceeded. Please try again later.'),
            $status >= 500 => __('The AI provider is currently unavailable. Please try again later.'),
            default => __('The AI provider returned an unexpected response.'),
        };
    }
}
