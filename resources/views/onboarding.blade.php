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
                    <p class="mb-6">
                        {{ __('Step 1 of 2: connect EuroNyxi to your inference provider. Your API key is stored encrypted and never leaves this instance.') }}
                    </p>

                    @if (session('error'))
                        <div class="mb-4 rounded-md bg-red-50 dark:bg-red-900/40 border border-red-300 dark:border-red-700 p-4" role="alert">
                            <p class="text-sm text-red-800 dark:text-red-200">{{ session('error') }}</p>
                        </div>
                    @endif

                    <form method="POST" action="{{ route('onboarding.models') }}">
                        @csrf

                        <!-- Provider -->
                        <div>
                            <x-input-label for="provider" :value="__('Provider')" />
                            <div class="mt-2 space-y-2" id="provider">
                                @foreach ($providers as $provider)
                                    <label class="flex items-center gap-3 cursor-pointer">
                                        <input
                                            type="radio"
                                            name="provider"
                                            value="{{ $provider->value }}"
                                            data-base-url="{{ $provider->baseUrl() }}"
                                            class="rounded border-gray-300 dark:border-gray-700 text-indigo-600 focus:ring-indigo-500 dark:focus:ring-indigo-600"
                                            @checked(old('provider', $connection['provider'] ?? 'hetzner') === $provider->value)
                                        />
                                        <span class="text-sm text-gray-900 dark:text-gray-100">{{ $provider->label() }}</span>
                                    </label>
                                @endforeach
                            </div>
                            <x-input-error :messages="$errors->get('provider')" class="mt-2" />
                        </div>

                        <!-- Base URL -->
                        <div class="mt-4">
                            <x-input-label for="base_url" :value="__('Base URL of the API')" />
                            <x-text-input
                                id="base_url"
                                class="block mt-1 w-full"
                                type="text"
                                name="base_url"
                                value="{{ old('base_url', $connection['base_url'] ?? 'https://inference.hetzner.com/v1') }}"
                                placeholder="https://inference.hetzner.com/v1"
                            />
                            <p class="text-xs text-gray-500 dark:text-gray-400 mt-1">
                                {{ __('OpenAI-compatible base URL including /v1. Hetzner and Mistral are preconfigured, the field just needs the default.') }}
                            </p>
                            <x-input-error :messages="$errors->get('base_url')" class="mt-2" />
                        </div>

                        <!-- API Key -->
                        <div class="mt-4">
                            <x-input-label for="api_key" :value="__('API key')" />
                            <x-text-input id="api_key" class="block mt-1 w-full" type="password" name="api_key" value="{{ old('api_key') }}" required autofocus />
                            <p class="text-xs text-gray-500 dark:text-gray-400 mt-1">
                                {{ __('The token of your inference provider, e.g. a Hetzner Inference or Mistral API key.') }}
                            </p>
                            <x-input-error :messages="$errors->get('api_key')" class="mt-2" />
                        </div>

                        <div class="flex items-center justify-end mt-6">
                            <x-primary-button>
                                {{ __('Load models') }}
                            </x-primary-button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    @push('scripts')
    <script>
        document.querySelectorAll('input[name="provider"]').forEach(function (radio) {
            radio.addEventListener('change', function () {
                var urlField = document.getElementById('base_url');
                urlField.value = radio.dataset.baseUrl || '';
            });
        });
    </script>
    @endpush
</x-app-layout>
