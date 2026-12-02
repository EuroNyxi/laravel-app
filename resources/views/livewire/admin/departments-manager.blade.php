<div class="space-y-6">
    <div class="flex items-center justify-between gap-4">
        <input
            type="search"
            wire:model.live.debounce.300ms="search"
            placeholder="{{ __('Search by department or head…') }}"
            class="block w-full max-w-xs rounded-md border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-indigo-500 dark:focus:border-indigo-600 focus:ring-indigo-500 dark:focus:ring-indigo-600 shadow-sm"
        >
        <span class="text-sm text-gray-500 dark:text-gray-400">
            {{ $departments->count() }} {{ __('departments') }}
        </span>
    </div>

    <div class="overflow-x-auto">
        <table class="min-w-full divide-y divide-gray-200 dark:divide-gray-700 text-sm">
            <thead class="text-left text-xs uppercase tracking-wider text-gray-500 dark:text-gray-400">
                <tr>
                    <th class="px-3 py-2">{{ __('Name') }}</th>
                    <th class="px-3 py-2">{{ __('Head') }}</th>
                    <th class="px-3 py-2">{{ __('Members') }}</th>
                    <th class="px-3 py-2"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                @foreach ($departments as $department)
                    <tr wire:key="dep-{{ $department->id }}" class="{{ $department->id === $editingId ? 'bg-indigo-50 dark:bg-gray-700' : '' }}">
                        <td class="px-3 py-2 font-medium text-gray-900 dark:text-gray-100">
                            {{ $department->name }}
                        </td>
                        <td class="px-3 py-2 text-gray-700 dark:text-gray-300">
                            {{ $department->head?->name ?? '—' }}
                        </td>
                        <td class="px-3 py-2 text-gray-700 dark:text-gray-300">
                            {{ $department->users_count }}
                        </td>
                        <td class="px-3 py-2 text-right whitespace-nowrap">
                            <button
                                type="button"
                                wire:click="startEditing('{{ $department->id }}')"
                                class="px-2 py-1 text-indigo-600 dark:text-indigo-400 hover:underline"
                            >
                                {{ __('Edit') }}
                            </button>
                            <button
                                type="button"
                                wire:click="deleteDepartment('{{ $department->id }}')"
                                wire:confirm="{{ __('Delete this department? Memberships are removed, assigned agents and API keys are detached.') }}"
                                class="px-2 py-1 text-red-600 dark:text-red-400 hover:underline"
                            >
                                {{ __('Delete') }}
                            </button>
                        </td>
                    </tr>
                @endforeach
                @if ($departments->isEmpty())
                    <tr>
                        <td colspan="4" class="px-3 py-6 text-center text-gray-500 dark:text-gray-400">
                            {{ __('No departments found.') }}
                        </td>
                    </tr>
                @endif
            </tbody>
        </table>
    </div>

    <div class="grid gap-6 md:grid-cols-2">
        <form wire:submit="createDepartment" class="space-y-3 border-t border-gray-200 dark:border-gray-700 pt-4">
            <h3 class="font-semibold text-gray-900 dark:text-gray-100">{{ __('New department') }}</h3>

            <div>
                <label for="name" class="block text-sm font-medium text-gray-700 dark:text-gray-300">{{ __('Name') }}</label>
                <input
                    id="name"
                    type="text"
                    wire:model.defer="name"
                    class="mt-1 block w-full rounded-md border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                >
                @error('name') <p class="mt-1 text-sm text-red-600 dark:text-red-400">{{ $message }}</p> @enderror
            </div>

            <div>
                <label for="headId" class="block text-sm font-medium text-gray-700 dark:text-gray-300">{{ __('Department head (optional)') }}</label>
                <select
                    id="headId"
                    wire:model.defer="headId"
                    class="mt-1 block w-full rounded-md border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                >
                    <option value="">{{ __('— none —') }}</option>
                    @foreach ($users as $user)
                        <option value="{{ $user->id }}">{{ $user->name }}</option>
                    @endforeach
                </select>
                @error('headId') <p class="mt-1 text-sm text-red-600 dark:text-red-400">{{ $message }}</p> @enderror
            </div>

            <button type="submit" class="inline-flex items-center px-4 py-2 bg-indigo-600 border border-transparent rounded-md font-semibold text-xs text-white uppercase tracking-widest hover:bg-indigo-500">
                {{ __('Create') }}
            </button>
        </form>

        @if ($editing)
            <form wire:submit="updateDepartment" class="space-y-3 border-t border-gray-200 dark:border-gray-700 pt-4">
                <h3 class="font-semibold text-gray-900 dark:text-gray-100">{{ __('Edit department') }}: {{ $editing->name }}</h3>

                <div>
                    <label for="edit-name" class="block text-sm font-medium text-gray-700 dark:text-gray-300">{{ __('Name') }}</label>
                    <input
                        id="edit-name"
                        type="text"
                        wire:model.defer="name"
                        class="mt-1 block w-full rounded-md border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                    >
                    @error('name') <p class="mt-1 text-sm text-red-600 dark:text-red-400">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label for="edit-head" class="block text-sm font-medium text-gray-700 dark:text-gray-300">{{ __('Department head') }}</label>
                    <select
                        id="edit-head"
                        wire:model.defer="headId"
                        class="mt-1 block w-full rounded-md border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                    >
                        <option value="">{{ __('— none —') }}</option>
                        @foreach ($users as $user)
                            <option value="{{ $user->id }}">{{ $user->name }}</option>
                        @endforeach
                    </select>
                    @error('headId') <p class="mt-1 text-sm text-red-600 dark:text-red-400">{{ $message }}</p> @enderror
                </div>

                <div>
                    <h4 class="text-sm font-medium text-gray-700 dark:text-gray-300">{{ __('Members') }}</h4>
                    <ul class="mt-1 space-y-1">
                        @foreach ($editing->users as $member)
                            <li wire:key="member-{{ $member->id }}" class="flex items-center justify-between">
                                <span class="text-sm text-gray-700 dark:text-gray-300">{{ $member->name }}</span>
                                <button
                                    type="button"
                                    wire:click="removeMember('{{ $member->id }}')"
                                    class="text-xs text-red-600 dark:text-red-400 hover:underline"
                                >
                                    {{ __('Remove') }}
                                </button>
                            </li>
                        @endforeach
                        @if ($editing->users->isEmpty())
                            <li class="text-sm text-gray-500 dark:text-gray-400">{{ __('No members yet.') }}</li>
                        @endif
                    </ul>
                    <div class="mt-2 flex gap-2">
                        <select
                            wire:model.defer="newMemberId"
                            class="block w-full rounded-md border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                        >
                            <option value="">{{ __('Select a user…') }}</option>
                            @foreach ($users as $user)
                                <option value="{{ $user->id }}">{{ $user->name }}</option>
                            @endforeach
                        </select>
                        <button
                            type="button"
                            wire:click="addMember"
                            class="shrink-0 px-3 py-2 bg-gray-200 dark:bg-gray-700 rounded-md text-xs font-semibold uppercase tracking-widest hover:bg-gray-300 dark:hover:bg-gray-600"
                        >
                            {{ __('Add') }}
                        </button>
                    </div>
                    @error('newMemberId') <p class="mt-1 text-sm text-red-600 dark:text-red-400">{{ $message }}</p> @enderror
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
</div>
