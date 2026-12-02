<?php

namespace Tests\Feature;

use App\Enums\ChatRole;
use App\Exceptions\AiProviderException;
use App\Models\AgentConfiguration;
use App\Models\AIModel;
use App\Models\ApiKey;
use App\Models\User;
use App\Services\AiChatService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AiChatServiceTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private AgentConfiguration $agent;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();

        $model = AIModel::create([
            'name' => 'zai-org/GLM-5.3',
            'display_name' => 'GLM 5.3 (Hetzner Inference)',
            'capabilities' => ['chat', 'tools'],
            'default_config' => [],
            'api_endpoint' => 'https://inference.example.test/v1/chat/completions',
            'is_active' => true,
        ]);

        $this->agent = AgentConfiguration::create([
            'user_id' => $this->user->id,
            'name' => 'Test agent',
            'configuration' => ['description' => 'A helpful assistant.'],
        ]);
        $this->agent->aiModels()->attach($model->id, ['is_default' => true]);

        ApiKey::create([
            'user_id' => $this->user->id,
            'key' => 'test-key',
            'is_active' => true,
        ]);
    }

    public function test_builds_messages_with_system_description_and_history(): void
    {
        $service = $this->app->make(AiChatService::class);

        $messages = $service->buildMessages($this->agent, [
            ['role' => 'user', 'content' => 'Hello'],
            ['role' => 'assistant', 'content' => 'Hi!'],
        ]);

        $this->assertSame([
            ['role' => 'system', 'content' => 'A helpful assistant.'],
            ['role' => 'user', 'content' => 'Hello'],
            ['role' => 'assistant', 'content' => 'Hi!'],
        ], $messages);
    }

    public function test_chat_messages_are_persisted_per_chat(): void
    {
        $chat = $this->agent->chats()->create(['title' => 'Test chat']);

        $message = $chat->messages()->create([
            'role' => ChatRole::User,
            'content' => 'Hello',
        ]);

        $this->assertSame(ChatRole::User, $message->role);
        $this->assertSame('user', $message->getRawOriginal('role'));
        $this->assertSame(1, $message->seq);
        $this->assertTrue($message->chat->agentConfiguration->is($this->agent));
    }

    public function test_stream_completion_yields_deltas(): void
    {
        Http::fake([
            '*' => Http::response(
                "data: {\"choices\":[{\"delta\":{\"content\":\"Hello\"}}]}\n\n".
                "data: {\"choices\":[{\"delta\":{\"content\":\" world\"}}]}\n\n".
                "data: [DONE]\n\n",
                200,
                ['Content-Type' => 'text/event-stream'],
            ),
        ]);

        $service = $this->app->make(AiChatService::class);

        $deltas = iterator_to_array($service->streamCompletion(
            $this->agent,
            $this->user,
            [['role' => 'user', 'content' => 'Hello']],
        ));

        $this->assertSame(['Hello', ' world'], $deltas);

        Http::assertSent(function ($request) {
            $payload = json_decode($request->body(), true);

            return $request->hasHeader('Authorization', 'Bearer test-key')
                && $payload['model'] === 'zai-org/GLM-5.3'
                && $payload['stream'] === true
                && $payload['messages'] === [['role' => 'user', 'content' => 'Hello']];
        });
    }

    public function test_stream_completion_maps_provider_errors_to_friendly_messages(): void
    {
        Http::fake([
            '*' => Http::response(['error' => ['message' => 'invalid key']], 401),
        ]);

        $service = $this->app->make(AiChatService::class);

        try {
            iterator_to_array($service->streamCompletion(
                $this->agent,
                $this->user,
                [['role' => 'user', 'content' => 'Hello']],
            ));

            $this->fail('AiProviderException was not thrown.');
        } catch (AiProviderException $exception) {
            $this->assertSame('The AI provider rejected the API key.', $exception->getMessage());
        }
    }

    public function test_throws_when_agent_has_no_model(): void
    {
        $this->agent->aiModels()->detach();

        $this->expectException(AiProviderException::class);
        $this->expectExceptionMessage('No AI model is configured for this agent.');

        iterator_to_array(
            $this->app->make(AiChatService::class)->streamCompletion($this->agent, $this->user, [])
        );
    }

    public function test_throws_when_user_has_no_active_api_key(): void
    {
        ApiKey::query()->update(['is_active' => false]);

        $this->expectException(AiProviderException::class);
        $this->expectExceptionMessage('No active API key found. Please complete the onboarding first.');

        iterator_to_array(
            $this->app->make(AiChatService::class)->streamCompletion($this->agent, $this->user, [])
        );
    }
}
