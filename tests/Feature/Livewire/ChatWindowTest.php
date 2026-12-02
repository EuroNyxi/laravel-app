<?php

namespace Tests\Feature\Livewire;

use App\Enums\ChatRole;
use App\Livewire\Chat\ChatWindow;
use App\Models\AgentConfiguration;
use App\Models\AIModel;
use App\Models\ApiKey;
use App\Models\Chat;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class ChatWindowTest extends TestCase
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

    /**
     * @return array<int, string>
     */
    private function streamBody(string ...$deltas): array
    {
        $body = [];

        foreach ($deltas as $delta) {
            $body[] = 'data: '.json_encode(['choices' => [['delta' => ['content' => $delta]]]]);
            $body[] = '';
        }

        $body[] = 'data: [DONE]';
        $body[] = '';

        return $body;
    }

    private function fakeStream(string ...$deltas): void
    {
        $body = implode("\n\n", $this->streamBody(...$deltas));

        // A fresh response per request: a static fake response body is a
        // single stream that is consumed by the first request.
        Http::fake([
            '*' => function () use ($body) {
                return Http::response($body, 200, ['Content-Type' => 'text/event-stream']);
            },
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
            ->assertSee('Ask your agent anything')
            ->assertSee('New chat');
    }

    public function test_message_is_sent_and_streamed_response_is_persisted(): void
    {
        $this->fakeStream('Hi', ' there');

        Livewire::actingAs($this->user)
            ->test(ChatWindow::class)
            ->set('message', 'Hello!')
            ->call('sendMessage')
            ->assertHasNoErrors()
            ->assertSet('isStreaming', false)
            ->assertSet('error', null)
            ->assertSet('message', '');

        $chat = Chat::query()->firstOrFail();

        $this->assertSame('Hello!', $chat->title);

        $this->assertDatabaseHas('chat_messages', [
            'chat_id' => $chat->id,
            'role' => 'user',
            'content' => 'Hello!',
            'seq' => 1,
        ]);

        $this->assertDatabaseHas('chat_messages', [
            'chat_id' => $chat->id,
            'role' => 'assistant',
            'content' => 'Hi there',
            'seq' => 2,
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
        $this->assertDatabaseCount('chats', 0);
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

    public function test_new_chat_action_starts_a_parallel_conversation(): void
    {
        $this->fakeStream('One', 'Two');

        Livewire::actingAs($this->user)
            ->test(ChatWindow::class)
            ->set('message', 'First question')
            ->call('sendMessage')
            ->call('newChat')
            ->assertSet('activeChatId', null)
            ->assertSet('message', '')
            ->set('message', 'Second question')
            ->call('sendMessage');

        $this->assertDatabaseCount('chats', 2);

        $first = Chat::where('title', 'First question')->firstOrFail();
        $second = Chat::where('title', 'Second question')->firstOrFail();

        $this->assertSame(['First question', 'OneTwo'], $first->messages()->orderBy('seq')->pluck('content')->all());
        $this->assertSame(['Second question', 'OneTwo'], $second->messages()->orderBy('seq')->pluck('content')->all());
    }

    public function test_llm_payload_only_contains_the_history_of_the_active_chat(): void
    {
        $bodies = [];

        Http::fake([
            '*' => function ($request) use (&$bodies) {
                $bodies[] = (string) $request->body();

                return Http::response(
                    implode("\n\n", $this->streamBody('Ok')),
                    200,
                    ['Content-Type' => 'text/event-stream'],
                );
            },
        ]);

        Livewire::actingAs($this->user)
            ->test(ChatWindow::class)
            ->set('message', 'Tell me about apples')
            ->call('sendMessage')
            ->call('newChat')
            ->set('message', 'Tell me about bananas')
            ->call('sendMessage');

        $this->assertCount(2, $bodies);
        $this->assertStringContainsString('Tell me about apples', $bodies[0]);
        $this->assertStringContainsString('Tell me about bananas', $bodies[1]);
        $this->assertStringNotContainsString('Tell me about apples', $bodies[1]);
    }

    public function test_full_history_of_the_active_chat_is_sent_to_the_llm(): void
    {
        $bodies = [];

        Http::fake([
            '*' => function ($request) use (&$bodies) {
                $bodies[] = json_decode((string) $request->body(), true);

                return Http::response(
                    implode("\n\n", $this->streamBody('Ok')),
                    200,
                    ['Content-Type' => 'text/event-stream'],
                );
            },
        ]);

        Livewire::actingAs($this->user)
            ->test(ChatWindow::class)
            ->set('message', 'Question one')
            ->call('sendMessage')
            ->set('message', 'Question two')
            ->call('sendMessage');

        $this->assertCount(2, $bodies);

        $contents = collect($bodies[1]['messages'])->pluck('content');

        $this->assertTrue($contents->contains('Question one'));
        $this->assertTrue($contents->contains('Ok'));
        $this->assertTrue($contents->contains('Question two'));
    }

    public function test_chat_can_be_selected_from_the_list(): void
    {
        $first = $this->agent->chats()->create(['title' => 'First chat']);
        $first->messages()->create(['role' => ChatRole::User, 'content' => 'Content of first chat']);

        $second = $this->agent->chats()->create(['title' => 'Second chat']);
        $second->messages()->create(['role' => ChatRole::User, 'content' => 'Content of second chat']);

        Livewire::actingAs($this->user)
            ->test(ChatWindow::class)
            ->assertSet('activeChatId', $second->id)
            ->assertSee('Content of second chat')
            ->call('selectChat', $first->id)
            ->assertSet('activeChatId', $first->id)
            ->assertSee('Content of first chat')
            ->assertDontSee('Content of second chat');
    }

    public function test_chat_of_another_agent_cannot_be_selected_or_deleted(): void
    {
        $otherUser = User::factory()->create();
        $otherAgent = AgentConfiguration::create([
            'user_id' => $otherUser->id,
            'name' => 'Other agent',
            'configuration' => ['description' => 'Nope.'],
        ]);
        $otherChat = $otherAgent->chats()->create(['title' => 'Foreign chat']);

        Livewire::actingAs($this->user)
            ->test(ChatWindow::class)
            ->call('selectChat', $otherChat->id)
            ->assertNotSet('activeChatId', $otherChat->id)
            ->call('deleteChat', $otherChat->id);

        $this->assertDatabaseHas('chats', ['id' => $otherChat->id]);
    }

    public function test_deleting_the_active_chat_switches_to_the_most_recent_remaining_one(): void
    {
        $first = $this->agent->chats()->create(['title' => 'First chat']);
        $second = $this->agent->chats()->create(['title' => 'Second chat']);

        Livewire::actingAs($this->user)
            ->test(ChatWindow::class)
            ->assertSet('activeChatId', $second->id)
            ->call('deleteChat', $second->id)
            ->assertSet('activeChatId', $first->id);

        $this->assertDatabaseMissing('chats', ['id' => $second->id]);
    }
}
