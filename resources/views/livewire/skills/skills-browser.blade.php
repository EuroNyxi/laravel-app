<div class="flex flex-col gap-6">
    <div class="flex gap-1 border-b border-gray-200 dark:border-gray-700" role="tablist">
        <button
            type="button"
            wire:click="tab = 'installed'"
            class="px-4 py-2 text-sm font-medium rounded-t-lg {{ $tab === 'installed' ? 'border-b-2 border-indigo-600 text-indigo-600 dark:text-indigo-400' : 'text-gray-500 dark:text-gray-400 hover:text-gray-700 dark:hover:text-gray-300' }}"
            role="tab"
        >
            {{ __('Installed skills') }}
        </button>
        <button
            type="button"
            wire:click="tab = 'marketplace'"
            class="px-4 py-2 text-sm font-medium rounded-t-lg {{ $tab === 'marketplace' ? 'border-b-2 border-indigo-600 text-indigo-600 dark:text-indigo-400' : 'text-gray-500 dark:text-gray-400 hover:text-gray-700 dark:hover:text-gray-300' }}"
            role="tab"
        >
            {{ __('Marketplace') }}
        </button>
        <button
            type="button"
            wire:click="tab = 'import'"
            class="px-4 py-2 text-sm font-medium rounded-t-lg {{ $tab === 'import' ? 'border-b-2 border-indigo-600 text-indigo-600 dark:text-indigo-400' : 'text-gray-500 dark:text-gray-400 hover:text-gray-700 dark:hover:text-gray-300' }}"
            role="tab"
        >
            {{ __('Import') }}
        </button>
    </div>

    @if ($status)
        <p class="text-sm text-green-600 dark:text-green-400" role="status">{{ $status }}</p>
    @endif

    @if ($error)
        <p class="text-sm text-red-600 dark:text-red-400" role="alert">{{ $error }}</p>
    @endif

    @if ($tab === 'installed')
        @if (count($installed) === 0)
            <p class="text-sm text-gray-500 dark:text-gray-400">
                {{ __('No skills are installed yet. Switch to the marketplace tab to browse available skills.') }}
            </p>
        @else
            <ul class="divide-y divide-gray-200 dark:divide-gray-700">
                @foreach ($installed as $row)
                    <li class="py-4 flex flex-col gap-2" wire:key="installed-{{ $row['id'] }}">
                        <div class="flex items-center justify-between gap-4">
                            <div>
                                <p class="font-medium text-gray-900 dark:text-gray-100">
                                    {{ $row['name'] }}
                                    <span class="text-xs text-gray-500 dark:text-gray-400">v{{ $row['version'] }}</span>
                                </p>
                                <p class="text-sm text-gray-500 dark:text-gray-400">{{ $row['description'] }}</p>
                            </div>
                            <div class="flex items-center gap-3 shrink-0">
                                @if ($row['source'])
                                    <span class="text-xs px-2 py-1 rounded {{ $row['source'] === \App\Enums\SkillSource::Local ? 'bg-amber-100 text-amber-800 dark:bg-amber-900 dark:text-amber-200' : 'bg-blue-100 text-blue-800 dark:bg-blue-900 dark:text-blue-200' }}">
                                        {{ $row['source'] === \App\Enums\SkillSource::Local ? __('local') : __('marketplace') }}
                                    </span>
                                @endif
                                <button
                                    type="button"
                                    wire:click="toggleEnabled('{{ $row['id'] }}')"
                                    class="inline-flex items-center px-3 py-1.5 border {{ $row['enabled'] ? 'border-indigo-600 bg-indigo-600 text-white' : 'border-gray-300 dark:border-gray-600 text-gray-700 dark:text-gray-300' }} rounded-md text-xs font-semibold uppercase tracking-wider"
                                >
                                    {{ $row['enabled'] ? __('Enabled') : __('Enable') }}
                                </button>
                                <button
                                    type="button"
                                    wire:click="uninstallSkill('{{ $row['id'] }}')"
                                    wire:loading.attr="disabled"
                                    class="inline-flex items-center px-3 py-1.5 border border-red-300 dark:border-red-700 text-red-600 dark:text-red-400 rounded-md text-xs font-semibold uppercase tracking-wider hover:bg-red-50 dark:hover:bg-red-900"
                                >
                                    {{ __('Uninstall') }}
                                </button>
                            </div>
                        </div>
                    </li>
                @endforeach
            </ul>
        @endif
    @elseif ($tab === 'marketplace')
        @if ($marketplaceError)
            <div class="rounded-md bg-yellow-50 dark:bg-yellow-900/40 border border-yellow-300 dark:border-yellow-700 p-4">
                <p class="text-sm text-yellow-800 dark:text-yellow-200" role="alert">{{ $marketplaceError }}</p>
                <p class="text-xs text-yellow-700 dark:text-yellow-300 mt-1">
                    {{ __('Your installed skills keep working. Try again later.') }}
                </p>
            </div>
        @endif

        @if (count($marketplaceRows) === 0 && ! $marketplaceError)
            <p class="text-sm text-gray-500 dark:text-gray-400">{{ __('The marketplace is empty.') }}</p>
        @endif

        <ul class="divide-y divide-gray-200 dark:divide-gray-700">
            @foreach ($marketplaceRows as $row)
                @php($entry = $row['entry'])
                <li class="py-4 flex flex-col gap-2" wire:key="marketplace-{{ $entry->id }}">
                    <div class="flex items-center justify-between gap-4">
                        <div>
                            <p class="font-medium text-gray-900 dark:text-gray-100">
                                {{ $entry->name }}
                                <span class="text-xs text-gray-500 dark:text-gray-400">v{{ $entry->version }}</span>
                                @if (count($entry->secrets) > 0)
                                    <span class="text-xs px-2 py-0.5 rounded bg-gray-100 dark:bg-gray-700 text-gray-600 dark:text-gray-300">{{ __('requires credentials') }}</span>
                                @endif
                            </p>
                            <p class="text-sm text-gray-500 dark:text-gray-400">{{ $entry->description }}</p>
                            <p class="text-xs text-gray-400 dark:text-gray-500 mt-0.5">
                                {{ __('by') }} {{ $entry->author }}
                                @if (count($entry->tags) > 0)
                                    &middot; {{ implode(', ', $entry->tags) }}
                                @endif
                            </p>
                        </div>
                        <div class="shrink-0">
                            @if ($row['local'])
                                <span class="text-xs px-2 py-1 rounded bg-amber-100 text-amber-800 dark:bg-amber-900 dark:text-amber-200">{{ __('installed locally') }}</span>
                            @elseif ($row['updateAvailable'])
                                <button
                                    type="button"
                                    wire:click="updateSkill('{{ $entry->id }}')"
                                    wire:loading.attr="disabled"
                                    class="inline-flex items-center px-3 py-1.5 bg-indigo-600 border border-transparent rounded-md text-xs font-semibold text-white uppercase tracking-wider hover:bg-indigo-500"
                                >
                                    {{ __('Update to') }} v{{ $entry->version }}
                                </button>
                            @elseif ($row['installed'])
                                <span class="text-xs px-2 py-1 rounded bg-green-100 text-green-800 dark:bg-green-900 dark:text-green-200">{{ __('Installed') }} (v{{ $row['installedVersion'] }})</span>
                            @else
                                <button
                                    type="button"
                                    wire:click="startInstall('{{ $entry->id }}')"
                                    wire:loading.attr="disabled"
                                    class="inline-flex items-center px-3 py-1.5 bg-indigo-600 border border-transparent rounded-md text-xs font-semibold text-white uppercase tracking-wider hover:bg-indigo-500"
                                >
                                    {{ __('Install') }}
                                </button>
                            @endif
                        </div>
                    </div>
                </li>
            @endforeach
        </ul>

        @if ($installingEntry)
            <form
                wire:submit="confirmInstall"
                class="rounded-md border border-gray-300 dark:border-gray-600 p-4 space-y-4"
            >
                <h3 class="font-semibold text-gray-900 dark:text-gray-100">
                    {{ __(':skill needs credentials', ['skill' => $installingEntry->name]) }}
                </h3>

                @foreach ($installingEntry->secrets as $secret)
                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300" for="secret-{{ $secret->name }}">
                            {{ $secret->label }}
                            @if ($secret->required)
                                <span class="text-red-600 dark:text-red-400">*</span>
                            @endif
                        </label>
                        <p class="text-xs text-gray-500 dark:text-gray-400 mb-1">{{ $secret->description }}</p>
                        <input
                            id="secret-{{ $secret->name }}"
                            type="password"
                            autocomplete="off"
                            wire:model="secretValues.{{ $secret->name }}"
                            class="block w-full rounded-md border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 shadow-sm"
                        />
                        @error('secretValues.' . $secret->name)
                            <p class="text-sm text-red-600 dark:text-red-400 mt-1">{{ $message }}</p>
                        @enderror
                    </div>
                @endforeach

                <div class="flex items-center gap-3">
                    <button
                        type="submit"
                        wire:loading.attr="disabled"
                        class="inline-flex items-center px-4 py-2 bg-indigo-600 border border-transparent rounded-md font-semibold text-xs text-white uppercase tracking-wider hover:bg-indigo-500"
                    >
                        {{ __('Install skill') }}
                    </button>
                    <button
                        type="button"
                        wire:click="cancelInstall"
                        class="inline-flex items-center px-4 py-2 border border-gray-300 dark:border-gray-600 rounded-md font-semibold text-xs text-gray-700 dark:text-gray-300 uppercase tracking-wider"
                    >
                        {{ __('Cancel') }}
                    </button>
                </div>
            </form>
        @endif
    @else
        @if ($pendingImport)
            <form
                wire:submit="confirmImport"
                class="rounded-md border border-gray-300 dark:border-gray-600 p-4 space-y-4"
            >
                <h3 class="font-semibold text-gray-900 dark:text-gray-100">
                    {{ __(':skill needs credentials', ['skill' => $pendingImport['name']]) }}
                </h3>

                @foreach ($pendingImportSecrets as $secret)
                    <div wire:key="import-secret-{{ $secret['name'] }}">
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300" for="import-secret-{{ $secret['name'] }}">
                            {{ $secret['label'] }}
                            @if ($secret['required'])
                                <span class="text-red-600 dark:text-red-400">*</span>
                            @endif
                        </label>
                        @if ($secret['description'])
                            <p class="text-xs text-gray-500 dark:text-gray-400 mb-1">{{ $secret['description'] }}</p>
                        @endif
                        <input
                            id="import-secret-{{ $secret['name'] }}"
                            type="password"
                            autocomplete="off"
                            wire:model="secretValues.{{ $secret['name'] }}"
                            class="block w-full rounded-md border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 shadow-sm"
                        />
                        @error('secretValues.' . $secret['name'])
                            <p class="text-sm text-red-600 dark:text-red-400 mt-1">{{ $message }}</p>
                        @enderror
                    </div>
                @endforeach

                <div class="flex items-center gap-3">
                    <button
                        type="submit"
                        wire:loading.attr="disabled"
                        class="inline-flex items-center px-4 py-2 bg-indigo-600 border border-transparent rounded-md font-semibold text-xs text-white uppercase tracking-wider hover:bg-indigo-500"
                    >
                        {{ __('Import skill') }}
                    </button>
                    <button
                        type="button"
                        wire:click="cancelImport"
                        class="inline-flex items-center px-4 py-2 border border-gray-300 dark:border-gray-600 rounded-md font-semibold text-xs text-gray-700 dark:text-gray-300 uppercase tracking-wider"
                    >
                        {{ __('Cancel') }}
                    </button>
                </div>
            </form>
        @else
            <form wire:submit="startArchiveImport" class="space-y-3">
                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300" for="skill-archive">
                    {{ __('Skill archive (.zip)') }}
                </label>
                <input
                    id="skill-archive"
                    type="file"
                    wire:model="archive"
                    class="block w-full text-sm text-gray-700 dark:text-gray-300 border-gray-300 dark:border-gray-700 dark:bg-gray-900 rounded-md shadow-sm"
                />
                @error('archive')
                    <p class="text-sm text-red-600 dark:text-red-400 mt-1">{{ $message }}</p>
                @enderror
                <button
                    type="submit"
                    wire:loading.attr="disabled"
                    class="inline-flex items-center px-4 py-2 bg-indigo-600 border border-transparent rounded-md font-semibold text-xs text-white uppercase tracking-wider hover:bg-indigo-500"
                >
                    {{ __('Import archive') }}
                </button>
            </form>

            <form wire:submit="startDirectoryImport" class="space-y-3">
                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300" for="skill-directory">
                    {{ __('Skill directory on the server') }}
                </label>
                <input
                    id="skill-directory"
                    type="text"
                    wire:model="importPath"
                    placeholder="/srv/skills/my-skill"
                    class="block w-full rounded-md border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 shadow-sm"
                />
                @error('importPath')
                    <p class="text-sm text-red-600 dark:text-red-400 mt-1">{{ $message }}</p>
                @enderror
                <button
                    type="submit"
                    wire:loading.attr="disabled"
                    class="inline-flex items-center px-4 py-2 bg-indigo-600 border border-transparent rounded-md font-semibold text-xs text-white uppercase tracking-wider hover:bg-indigo-500"
                >
                    {{ __('Import directory') }}
                </button>
            </form>

            <p class="text-xs text-gray-500 dark:text-gray-400">
                {{ __('Imported skills are marked as local and are never updated from the marketplace.') }}
            </p>
        @endif
    @endif
</div>
