<div class="flex flex-col">
    <div class="space-y-3 mb-4">
        @foreach ($messages as $chatMessage)
            <div wire:key="chat-message-{{ $chatMessage->id }}" class="flex {{ $chatMessage->role === \App\Enums\ChatRole::User ? 'justify-end' : 'justify-start' }}">
                <div class="max-w-2xl rounded-lg px-4 py-2 shadow-sm {{ $chatMessage->role === \App\Enums\ChatRole::User ? 'bg-indigo-600 text-white' : 'bg-gray-100 dark:bg-gray-700 dark:text-gray-100' }}">
                    <p class="text-sm whitespace-pre-wrap break-words">{{ $chatMessage->content }}</p>
                </div>
            </div>
        @endforeach

        <div wire:loading.flex class="hidden justify-start" wire:target="sendMessage">
            <div class="max-w-2xl rounded-lg px-4 py-2 shadow-sm bg-gray-100 dark:bg-gray-700 dark:text-gray-100">
                <p id="chat-stream" class="text-sm whitespace-pre-wrap break-words"></p>
            </div>
        </div>

        @if ($error)
            <p class="text-sm text-red-600 dark:text-red-400" role="alert">{{ $error }}</p>
        @endif
    </div>

    <form wire:submit="sendMessage" class="flex items-start gap-3 border-t border-gray-200 dark:border-gray-700 pt-4">
        <textarea
            wire:model.defer="message"
            rows="2"
            placeholder="{{ __('Ask your agent anything…') }}"
            class="block w-full rounded-md border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-indigo-500 dark:focus:border-indigo-600 focus:ring-indigo-500 dark:focus:ring-indigo-600 shadow-sm"
        ></textarea>

        <button
            type="submit"
            wire:loading.attr="disabled"
            wire:target="sendMessage"
            class="shrink-0 inline-flex items-center px-4 py-2 bg-indigo-600 border border-transparent rounded-md font-semibold text-xs text-white uppercase tracking-widest hover:bg-indigo-500 active:bg-indigo-700 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2 dark:focus:ring-offset-gray-800 disabled:opacity-25 transition ease-in-out duration-150"
        >
            {{ __('Send') }}
        </button>
    </form>

    @if ($errors->has('message'))
        <p class="text-sm text-red-600 dark:text-red-400 mt-2">{{ $errors->first('message') }}</p>
    @endif
</div>
