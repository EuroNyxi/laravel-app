<?php

namespace App\Livewire\Chat;

use App\Enums\ChatRole;
use App\Exceptions\AiProviderException;
use App\Models\AgentConfiguration;
use App\Models\Chat;
use App\Models\ChatMessage;
use App\Services\AiChatService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Livewire\Component;

class ChatWindow extends Component
{
    #[Locked]
    public ?AgentConfiguration $agent = null;

    /**
     * Active chat id. Null means "new chat" (the chat is created with the
     * first message, so empty chats never pile up).
     */
    #[Locked]
    public ?string $activeChatId = null;

    public string $message = '';

    public bool $isStreaming = false;

    public ?string $error = null;

    public function mount(): ?RedirectResponse
    {
        $this->agent = Auth::user()->agentConfigurations()->first();

        if ($this->agent === null) {
            return redirect()->route('onboarding.index');
        }

        $this->activeChatId = $this->agent->chats()->latest('updated_at')->value('id');

        return null;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'message' => ['required', 'string', 'max:4000'],
        ];
    }

    public function newChat(): void
    {
        $this->activeChatId = null;
        $this->error = null;
        $this->reset('message');
    }

    public function selectChat(string $chatId): void
    {
        if ($this->agent->chats()->whereKey($chatId)->doesntExist()) {
            return;
        }

        $this->activeChatId = $chatId;
        $this->error = null;
        $this->reset('message');
    }

    public function deleteChat(string $chatId): void
    {
        $chat = $this->agent->chats()->find($chatId);

        if ($chat === null) {
            return;
        }

        $chat->delete();

        if ($this->activeChatId === $chatId) {
            $this->activeChatId = $this->agent->chats()->latest('updated_at')->value('id');
        }
    }

    public function sendMessage(): void
    {
        $this->validate();

        $this->error = null;

        $content = $this->message;
        $this->reset('message');

        $chat = $this->resolveChat($content);
        $this->activeChatId = $chat->id;

        $chat->messages()->create([
            'role' => ChatRole::User,
            'content' => $content,
        ]);

        $service = app(AiChatService::class);

        $history = $chat->messages()
            ->orderBy('seq')
            ->get()
            ->map(fn (ChatMessage $chatMessage) => [
                'role' => $chatMessage->role->value,
                'content' => $chatMessage->content,
            ])
            ->all();

        $this->isStreaming = true;
        $fullResponse = '';

        try {
            foreach (
                $service->streamCompletion(
                    $this->agent,
                    Auth::user(),
                    $service->buildMessages($this->agent, $history),
                ) as $delta
            ) {
                $fullResponse .= $delta;

                $this->stream(to: 'chat-stream', content: $delta, replace: false);
            }

            $chat->messages()->create([
                'role' => ChatRole::Assistant,
                'content' => $fullResponse,
            ]);

            $chat->touch();
        } catch (AiProviderException $exception) {
            $this->error = $exception->getMessage();
        } finally {
            $this->isStreaming = false;
        }
    }

    private function resolveChat(string $firstMessage): Chat
    {
        if ($this->activeChatId !== null) {
            $chat = $this->agent->chats()->find($this->activeChatId);

            if ($chat !== null) {
                return $chat;
            }
        }

        return $this->agent->chats()->create([
            'title' => Str::limit($firstMessage, 48),
        ]);
    }

    public function render()
    {
        $chats = $this->agent === null
            ? collect()
            : $this->agent->chats()->latest('updated_at')->get();

        $activeChat = $this->activeChatId === null
            ? null
            : $chats->firstWhere('id', $this->activeChatId);

        return view('livewire.chat.chat-window', [
            'chats' => $chats,
            'activeChat' => $activeChat,
            'messages' => $activeChat === null ? collect() : $activeChat->messages()->get(),
        ]);
    }
}
