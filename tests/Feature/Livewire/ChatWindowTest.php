<?php

namespace Tests\Feature\Livewire;

use App\Livewire\Chat\ChatWindow;
use App\Models\AgentConfiguration;
use App\Models\AIModel;
use App\Models\ApiKey;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class ChatWindowTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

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

        $agent = AgentConfiguration::create([
            'user_id' => $this->user->id,
            'name' => 'Test agent',
            'configuration' => ['description' => 'A helpful assistant.'],
        ]);
        $agent->aiModels()->attach($model->id, ['is_default' => true]);

        ApiKey::create([
            'user_id' => $this->user->id,
            'key' => 'test-key',
            'is_active' => true,
        ]);
    }

    public function test_chat_page_requires_authentication(): void
    {
        $this->get('/chat')->assertRedirect(route('login'));
    }

    public function test_chat_page_is_rendered_for_onboarded_users(): void
    {
        $this->actingAs($this->user)
            ->get('/chat')
            ->assertOk()
            ->assertSee('Ask your agent anything');
    }

    public function test_message_is_sent_and_streamed_response_is_persisted(): void
    {
        Http::fake([
            '*' => Http::response(
                "data: {\"choices\":[{\"delta\":{\"content\":\"Hi\"}}]}\n\n".
                "data: {\"choices\":[{\"delta\":{\"content\":\" there\"}}]}\n\n".
                "data: [DONE]\n\n",
                200,
                ['Content-Type' => 'text/event-stream'],
            ),
        ]);

        Livewire::actingAs($this->user)
            ->test(ChatWindow::class)
            ->set('message', 'Hello!')
            ->call('sendMessage')
            ->assertHasNoErrors()
            ->assertSet('isStreaming', false)
            ->assertSet('error', null);

        $this->assertDatabaseHas('chat_messages', [
            'role' => 'user',
            'content' => 'Hello!',
        ]);

        $this->assertDatabaseHas('chat_messages', [
            'role' => 'assistant',
            'content' => 'Hi there',
        ]);
    }

    public function test_empty_message_is_rejected(): void
    {
        Livewire::actingAs($this->user)
            ->test(ChatWindow::class)
            ->set('message', '')
            ->call('sendMessage')
            ->assertHasErrors(['message']);

        $this->assertDatabaseCount('chat_messages', 0);
    }

    public function test_provider_error_is_surfaced_in_the_chat(): void
    {
        Http::fake([
            '*' => Http::response(['error' => ['message' => 'invalid key']], 401),
        ]);

        Livewire::actingAs($this->user)
            ->test(ChatWindow::class)
            ->set('message', 'Hello!')
            ->call('sendMessage')
            ->assertSet('error', 'The AI provider rejected the API key.');

        $this->assertDatabaseHas('chat_messages', [
            'role' => 'user',
            'content' => 'Hello!',
        ]);

        $this->assertDatabaseCount('chat_messages', 1);
    }
}
