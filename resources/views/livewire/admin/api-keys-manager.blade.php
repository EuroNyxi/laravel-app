<div class="space-y-6">
    <div class="flex items-center justify-between gap-4">
        <input
            type="search"
            wire:model.live.debounce.300ms="search"
            placeholder="{{ __('Search by user or department…') }}"
            class="block w-full max-w-xs rounded-md border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-indigo-500 dark:focus:border-indigo-600 focus:ring-indigo-500 dark:focus:ring-indigo-600 shadow-sm"
        >
        <span class="text-sm text-gray-500 dark:text-gray-400">
            {{ $apiKeys->count() }} {{ __('API keys') }}
        </span>
    </div>

    <div class="overflow-x-auto">
        <table class="min-w-full divide-y divide-gray-200 dark:divide-gray-700 text-sm">
            <thead class="text-left text-xs uppercase tracking-wider text-gray-500 dark:text-gray-400">
                <tr>
                    <th class="px-3 py-2">{{ __('Key') }}</th>
                    <th class="px-3 py-2">{{ __('User') }}</th>
                    <th class="px-3 py-2">{{ __('Department') }}</th>
                    <th class="px-3 py-2">{{ __('Status') }}</th>
                    <th class="px-3 py-2"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                @foreach ($apiKeys as $apiKey)
                    <tr wire:key="key-{{ $apiKey->id }}" class="{{ $apiKey->id === $editingId ? 'bg-indigo-50 dark:bg-gray-700' : '' }}">
                        <td class="px-3 py-2 font-mono text-gray-500 dark:text-gray-400">{{ __('********') }}</td>
                        <td class="px-3 py-2 text-gray-700 dark:text-gray-300">{{ $apiKey->user?->name ?? '—' }}</td>
                        <td class="px-3 py-2 text-gray-700 dark:text-gray-300">{{ $apiKey->department?->name ?? '—' }}</td>
                        <td class="px-3 py-2">
                            @if ($apiKey->is_active)
                                <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-green-100 text-green-800 dark:bg-green-900 dark:text-green-300">
                                    {{ __('active') }}
                                </span>
                            @else
                                <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-gray-100 text-gray-600 dark:bg-gray-700 dark:text-gray-400">
                                    {{ __('inactive') }}
                                </span>
                            @endif
                        </td>
                        <td class="px-3 py-2 text-right whitespace-nowrap">
                            <button
                                type="button"
                                wire:click="toggleActive('{{ $apiKey->id }}')"
                                class="px-2 py-1 text-indigo-600 dark:text-indigo-400 hover:underline"
                            >
                                {{ $apiKey->is_active ? __('Deactivate') : __('Activate') }}
                            </button>
                            <button
                                type="button"
                                wire:click="startEditing('{{ $apiKey->id }}')"
                                class="px-2 py-1 text-indigo-600 dark:text-indigo-400 hover:underline"
                            >
                                {{ __('Assign') }}
                            </button>
                            <button
                                type="button"
                                wire:click="deleteKey('{{ $apiKey->id }}')"
                                wire:confirm="{{ __('Delete this API key? The user will lose chat access if it is their only key.') }}"
                                class="px-2 py-1 text-red-600 dark:text-red-400 hover:underline"
                            >
                                {{ __('Delete') }}
                            </button>
                        </td>
                    </tr>
                @endforeach
                @if ($apiKeys->isEmpty())
                    <tr>
                        <td colspan="5" class="px-3 py-6 text-center text-gray-500 dark:text-gray-400">
                            {{ __('No API keys found.') }}
                        </td>
                    </tr>
                @endif
            </tbody>
        </table>
    </div>

    <p class="text-xs text-gray-500 dark:text-gray-400">
        {{ __('API keys are stored encrypted and are never displayed.') }}
    </p>

    @if ($editing)
        <form wire:submit="updateKey" class="space-y-3 border-t border-gray-200 dark:border-gray-700 pt-4 max-w-2xl">
            <h3 class="font-semibold text-gray-900 dark:text-gray-100">{{ __('Assign API key') }}</h3>

            <div class="grid gap-3 md:grid-cols-2">
                <div>
                    <label for="key-user" class="block text-sm font-medium text-gray-700 dark:text-gray-300">{{ __('User') }}</label>
                    <select
                        id="key-user"
                        wire:model.defer="userId"
                        class="mt-1 block w-full rounded-md border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                    >
                        <option value="">{{ __('— global —') }}</option>
                        @foreach ($users as $user)
                            <option value="{{ $user->id }}">{{ $user->name }}</option>
                        @endforeach
                    </select>
                    @error('userId') <p class="mt-1 text-sm text-red-600 dark:text-red-400">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label for="key-department" class="block text-sm font-medium text-gray-700 dark:text-gray-300">{{ __('Department') }}</label>
                    <select
                        id="key-department"
                        wire:model.defer="departmentId"
                        class="mt-1 block w-full rounded-md border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                    >
                        <option value="">{{ __('— none —') }}</option>
                        @foreach ($departments as $department)
                            <option value="{{ $department->id }}">{{ $department->name }}</option>
                        @endforeach
                    </select>
                    @error('departmentId') <p class="mt-1 text-sm text-red-600 dark:text-red-400">{{ $message }}</p> @enderror
                </div>
            </div>

            <div class="flex gap-2">
                <button type="submit" class="inline-flex items-center px-4 py-2 bg-indigo-600 border border-transparent rounded-md font-semibold text-xs text-white uppercase tracking-widest hover:bg-indigo-500">
                    {{ __('Save') }}
                </button>
                <button
                    type="button"
                    wire:click="cancelEditing"
                    class="inline-flex items-center px-4 py-2 bg-gray-200 dark:bg-gray-700 rounded-md font-semibold text-xs uppercase tracking-widest hover:bg-gray-300 dark:hover:bg-gray-600"
                >
                    {{ __('Cancel') }}
                </button>
            </div>
        </form>
    @endif
</div>
