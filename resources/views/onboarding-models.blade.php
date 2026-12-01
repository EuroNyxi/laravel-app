<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight">
            {{ __('Welcome to EuroNyxi') }}
        </h2>
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
            <div class="bg-white dark:bg-gray-800 overflow-hidden shadow-sm sm:rounded-lg">
                <div class="p-6 text-gray-900 dark:text-gray-100">
                    <p class="mb-4">
                        {{ __('Step 2 of 2: pick your model and name your first agent.') }}
                    </p>

                    <div class="mb-4 rounded-md bg-gray-50 dark:bg-gray-900/50 border border-gray-200 dark:border-gray-700 p-4 flex items-center justify-between gap-4">
                        <div class="text-sm">
                            <p><span class="font-medium">{{ $provider->label() }}</span>
                                &middot; <code class="text-xs">{{ $baseUrl }}</code>
                            </p>
                            <p class="text-xs text-gray-500 dark:text-gray-400 mt-1">
                                {{ __('API key received and stored encrypted for this setup.') }}
                            </p>
                        </div>
                        <a href="{{ route('onboarding.index') }}" class="text-xs font-semibold uppercase tracking-wider text-indigo-600 dark:text-indigo-400 hover:underline shrink-0">
                            {{ __('Change connection') }}
                        </a>
                    </div>

                    @if ($catalogError)
                        <div class="mb-4 rounded-md bg-yellow-50 dark:bg-yellow-900/40 border border-yellow-300 dark:border-yellow-700 p-4" role="alert">
                            <p class="text-sm text-yellow-800 dark:text-yellow-200">{{ $catalogError }}</p>
                            <p class="text-xs text-yellow-700 dark:text-yellow-300 mt-1">
                                {{ __('The curated list below is offered as a fallback. You can also enter the model name by hand.') }}
                            </p>
                        </div>
                    @endif

                    <form method="POST" action="{{ route('onboarding.store') }}">
                        @csrf

                        <!-- Model selection -->
                        <div>
                            <x-input-label for="model_name" :value="__('Preferred AI model')" />
                            <select
                                id="model_name"
                                name="model_name"
                                class="block mt-1 w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-indigo-500 dark:focus:border-indigo-600 focus:ring-indigo-500 dark:focus:ring-indigo-600 rounded-md shadow-sm"
                                @if(count($models) === 0) disabled @endif
                            >
                                @if ($modelsLoaded)
                                    <option value="">{{ __('Models loaded from the provider') }}</option>
                                @elseif (count($models) > 0)
                                    <option value="">{{ __('Suggested models') }}</option>
                                @else
                                    <option value="">{{ __('No model list available') }}</option>
                                @endif
                                @foreach ($models as $model)
                                    <option value="{{ $model }}" @selected(old('model_name') === $model)>{{ $model }}</option>
                                @endforeach
                            </select>
                            <x-input-error :messages="$errors->get('model_name')" class="mt-2" />
                        </div>

                        <!-- Manual model name -->
                        <div class="mt-4">
                            <x-input-label for="model_name_custom" :value="__('Or type a model name by hand')" />
                            <x-text-input
                                id="model_name_custom"
                                class="block mt-1 w-full"
                                type="text"
                                name="model_name_custom"
                                value="{{ old('model_name_custom') }}"
                                placeholder="e.g. zai-org/GLM-5.3"
                            />
                            <p class="text-xs text-gray-500 dark:text-gray-400 mt-1">
                                {{ __('When filled, this overrides the selection above.') }}
                            </p>
                        </div>

                        <!-- Agent name -->
                        <div class="mt-4">
                            <x-input-label for="agent_name" :value="__('Name of your first AI agent')" />
                            <x-text-input id="agent_name" class="block mt-1 w-full" type="text" name="agent_name" value="{{ old('agent_name', 'Default Agent') }}" required />
                            <x-input-error :messages="$errors->get('agent_name')" class="mt-2" />
                        </div>

                        <div class="flex items-center justify-between mt-6">
                            <a href="{{ route('onboarding.index') }}" class="inline-flex items-center px-4 py-2 border border-gray-300 dark:border-gray-600 rounded-md font-semibold text-xs text-gray-700 dark:text-gray-300 uppercase tracking-wider">
                                {{ __('Back') }}
                            </a>
                            <x-primary-button>
                                {{ __('Complete setup') }}
                            </x-primary-button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
