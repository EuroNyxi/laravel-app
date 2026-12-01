<?php

namespace App\Http\Controllers;

use App\Enums\AiProvider;
use App\Exceptions\ModelCatalogException;
use App\Http\Requests\OnboardingConnectionRequest;
use App\Http\Requests\OnboardingRequest;
use App\Models\AIModel;
use App\Services\ModelCatalogService;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class OnboardingController extends Controller
{
    /**
     * Step 1: choose a provider, its base URL and the API key.
     */
    public function index(Request $request): View|RedirectResponse
    {
        if ($request->user()->hasCompletedOnboarding()) {
            return redirect()->route('dashboard');
        }

        return view('onboarding', [
            'providers' => AiProvider::cases(),
            'connection' => $request->session()->get('onboarding.connection'),
        ]);
    }

    /**
     * Validate the connection, fetch the model catalogue and move on to
     * step 2. The API key never travels through the HTML: it is stored
     * encrypted in the session for the final step.
     */
    public function models(OnboardingConnectionRequest $request): RedirectResponse
    {
        $provider = AiProvider::from($request->validated('provider'));
        $baseUrl = rtrim((string) ($request->validated('base_url') ?: $provider->baseUrl()), '/');
        $apiKey = (string) $request->validated('api_key');

        $catalog = app(ModelCatalogService::class);

        $fetched = null;
        $catalogError = null;

        try {
            $fetched = $catalog->listModels($baseUrl, $apiKey);
        } catch (ModelCatalogException $exception) {
            $catalogError = $exception->getMessage();
        }

        $loaded = $fetched !== null && $fetched !== [];

        $request->session()->put('onboarding.connection', [
            'provider' => $provider->value,
            'base_url' => $baseUrl,
            // The session store is not encrypted by default, the key is.
            'api_key' => Crypt::encryptString($apiKey),
        ]);
        $request->session()->put('onboarding.models', $loaded ? $fetched : $catalog->suggestions($provider));
        $request->session()->put('onboarding.models_loaded', $loaded);
        $request->session()->flash('onboarding.catalog_error', $catalogError);

        return redirect()->route('onboarding.models');
    }

    /**
     * Step 2: pick the model and name the first agent.
     */
    public function showModels(Request $request): View|RedirectResponse
    {
        if ($request->user()->hasCompletedOnboarding()) {
            return redirect()->route('dashboard');
        }

        $connection = $request->session()->get('onboarding.connection');
        $models = $request->session()->get('onboarding.models');

        if (! is_array($connection) || ! is_array($models)) {
            return redirect()->route('onboarding.index');
        }

        return view('onboarding-models', [
            'provider' => AiProvider::from($connection['provider']),
            'baseUrl' => $connection['base_url'],
            'models' => $models,
            'modelsLoaded' => (bool) $request->session()->get('onboarding.models_loaded', false),
            'catalogError' => $request->session()->get('onboarding.catalog_error'),
        ]);
    }

    /**
     * Complete the onboarding: store the API key, create or update the
     * model record pointing at the chosen endpoint, and create the
     * initial agent with the model as default.
     */
    public function store(OnboardingRequest $request): RedirectResponse
    {
        $connection = $request->session()->pull('onboarding.connection');
        $request->session()->forget(['onboarding.models', 'onboarding.models_loaded', 'onboarding.catalog_error']);

        if (! is_array($connection)) {
            return redirect()
                ->route('onboarding.index')
                ->with('error', __('Please check your provider connection first.'));
        }

        try {
            $apiKey = Crypt::decryptString($connection['api_key']);
        } catch (DecryptException) {
            return redirect()
                ->route('onboarding.index')
                ->with('error', __('Your session expired. Please start again.'));
        }

        $provider = AiProvider::from($connection['provider']);
        $baseUrl = (string) $connection['base_url'];
        $user = $request->user();

        DB::transaction(function () use ($request, $user, $apiKey, $provider, $baseUrl): void {
            $user->apiKeys()->create([
                'key' => $apiKey,
                'is_active' => true,
            ]);

            $agentConfiguration = $user->agentConfigurations()->create([
                'name' => $request->validated('agent_name'),
                'configuration' => [
                    'description' => "Initial agent for {$user->name}",
                ],
            ]);

            $modelName = $request->validated('model_name');

            $model = AIModel::query()->updateOrCreate(
                ['name' => $modelName],
                [
                    'display_name' => $modelName.' ('.$provider->label().')',
                    'capabilities' => ['chat', 'tools'],
                    'default_config' => [],
                    'api_endpoint' => $baseUrl.'/chat/completions',
                    'is_active' => true,
                ],
            );

            $agentConfiguration->aiModels()->attach($model->id, [
                'is_default' => true,
            ]);
        });

        return redirect()
            ->route('dashboard')
            ->with('status', __('Onboarding completed successfully.'));
    }
}
