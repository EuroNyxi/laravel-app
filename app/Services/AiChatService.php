<?php

namespace App\Services;

use App\Enums\ChatRole;
use App\Exceptions\AiProviderException;
use App\Models\AgentConfiguration;
use App\Models\AIModel;
use App\Models\ApiKey;
use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

class AiChatService
{
    /**
     * Maximum number of history messages sent to the provider in one request.
     */
    private const MAX_HISTORY_MESSAGES = 40;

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
     * Request a streamed completion from the agent's default model and yield
     * content deltas as they arrive (OpenAI-compatible SSE format).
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
