<?php

namespace App\Livewire\Chat;

use App\Enums\ChatRole;
use App\Exceptions\AiProviderException;
use App\Models\AgentConfiguration;
use App\Services\AiChatService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Component;

class ChatWindow extends Component
{
    #[Locked]
    public ?AgentConfiguration $agent = null;

    public string $message = '';

    public bool $isStreaming = false;

    public ?string $error = null;

    public function mount(): ?RedirectResponse
    {
        $this->agent = Auth::user()->agentConfigurations()->first();

        if ($this->agent === null) {
            return redirect()->route('onboarding.index');
        }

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

    public function sendMessage(): void
    {
        $this->validate();

        $this->error = null;

        $content = $this->message;
        $this->reset('message');

        $this->agent->chatMessages()->create([
            'role' => ChatRole::User,
            'content' => $content,
        ]);

        $service = app(AiChatService::class);

        $history = $this->agent
            ->chatMessages()
            ->orderBy('created_at')
            ->get()
            ->map(fn ($chatMessage) => [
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

            $this->agent->chatMessages()->create([
                'role' => ChatRole::Assistant,
                'content' => $fullResponse,
            ]);
        } catch (AiProviderException $exception) {
            $this->error = $exception->getMessage();
        } finally {
            $this->isStreaming = false;
        }
    }

    public function render()
    {
        return view('livewire.chat.chat-window', [
            'messages' => $this->agent?->chatMessages()->orderBy('created_at')->get() ?? collect(),
        ]);
    }
}
