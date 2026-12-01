<?php

namespace App\Http\Controllers;

use App\Http\Requests\OnboardingRequest;
use App\Models\AIModel;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class OnboardingController extends Controller
{
    /**
     * Show the onboarding form for single-user installations.
     */
    public function index(Request $request): View|RedirectResponse
    {
        if ($request->user()->hasCompletedOnboarding()) {
            return redirect()->route('dashboard');
        }

        $models = AIModel::query()
            ->where('is_active', true)
            ->orderBy('display_name')
            ->get();

        return view('onboarding', ['models' => $models]);
    }

    /**
     * Store the API key, the selected model, and the initial agent configuration.
     */
    public function store(OnboardingRequest $request): RedirectResponse
    {
        $user = $request->user();

        DB::transaction(function () use ($request, $user): void {
            $user->apiKeys()->create([
                'key' => $request->validated('api_key'),
                'is_active' => true,
            ]);

            $agentConfiguration = $user->agentConfigurations()->create([
                'name' => $request->validated('agent_name'),
                'configuration' => [
                    'description' => "Initial agent for {$user->name}",
                ],
            ]);

            $agentConfiguration->aiModels()->attach($request->validated('model_id'), [
                'is_default' => true,
            ]);
        });

        return redirect()
            ->route('dashboard')
            ->with('status', __('Onboarding completed successfully.'));
    }
}
