<?php

namespace Tests\Feature;

use App\Models\AgentConfiguration;
use App\Models\AIModel;
use App\Models\ApiKey;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class OnboardingTest extends TestCase
{
    use RefreshDatabase;

    private function createModel(array $attributes = []): AIModel
    {
        return AIModel::create(array_merge([
            'name' => 'zai-org/GLM-5.3',
            'display_name' => 'GLM 5.3 (Hetzner Inference)',
            'capabilities' => ['chat', 'tools'],
            'default_config' => [],
            'api_endpoint' => 'https://inference.hetzner.com/v1/chat/completions',
            'is_active' => true,
        ], $attributes));
    }

    private function completeOnboarding(User $user): void
    {
        ApiKey::create([
            'user_id' => $user->id,
            'key' => 'inference-token',
            'is_active' => true,
        ]);

        AgentConfiguration::create([
            'user_id' => $user->id,
            'name' => 'Existing agent',
            'configuration' => ['description' => 'created before onboarding'],
        ]);
    }

    public function test_guests_are_redirected_to_login(): void
    {
        $this->get('/onboarding')->assertRedirect(route('login'));
    }

    public function test_onboarding_screen_can_be_rendered_for_new_users(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get('/onboarding');

        $response->assertOk();
        $response->assertSee('Preferred AI model');
    }

    public function test_onboarding_is_skipped_when_already_completed(): void
    {
        $user = User::factory()->create();
        $this->completeOnboarding($user);

        $this->actingAs($user)
            ->get('/onboarding')
            ->assertRedirect(route('dashboard'));
    }

    public function test_dashboard_redirects_to_onboarding_until_completed(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get('/dashboard')
            ->assertRedirect(route('onboarding.index'));

        $this->completeOnboarding($user);

        $this->actingAs($user)->get('/dashboard')->assertOk();
    }

    public function test_onboarding_can_be_completed(): void
    {
        $user = User::factory()->create();
        $model = $this->createModel();

        $response = $this->actingAs($user)->post('/onboarding', [
            'api_key' => 'inference-token-123',
            'model_id' => $model->id,
            'agent_name' => 'My first agent',
        ]);

        $response->assertRedirect(route('dashboard'));
        $response->assertSessionHas('status');

        $this->assertTrue($user->hasCompletedOnboarding());

        $this->assertDatabaseHas('api_keys', [
            'user_id' => $user->id,
            'is_active' => true,
        ]);

        $this->assertDatabaseHas('agent_configurations', [
            'user_id' => $user->id,
            'name' => 'My first agent',
        ]);

        $agentConfiguration = $user->agentConfigurations()->first();

        $this->assertDatabaseHas('agentconfiguration_ai_model', [
            'agentconfiguration_id' => $agentConfiguration->id,
            'ai_model_id' => $model->id,
            'is_default' => true,
        ]);
    }

    public function test_api_key_is_stored_encrypted(): void
    {
        $user = User::factory()->create();
        $model = $this->createModel();

        $this->actingAs($user)->post('/onboarding', [
            'api_key' => 'inference-token-123',
            'model_id' => $model->id,
            'agent_name' => 'My first agent',
        ]);

        $storedKey = DB::table('api_keys')->where('user_id', $user->id)->value('key');

        $this->assertNotSame('inference-token-123', $storedKey);
        $this->assertSame('inference-token-123', $user->apiKeys()->first()->key);
    }

    public function test_onboarding_requires_all_fields(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post('/onboarding', []);

        $response->assertSessionHasErrors(['api_key', 'model_id', 'agent_name']);
        $this->assertDatabaseCount('api_keys', 0);
        $this->assertDatabaseCount('agent_configurations', 0);
        $this->assertDatabaseCount('agentconfiguration_ai_model', 0);
    }

    public function test_onboarding_rejects_unknown_or_inactive_models(): void
    {
        $user = User::factory()->create();
        $inactiveModel = $this->createModel([
            'name' => 'inactive-model',
            'is_active' => false,
        ]);

        $this->actingAs($user)
            ->post('/onboarding', [
                'api_key' => 'inference-token-123',
                'model_id' => $inactiveModel->id,
                'agent_name' => 'My first agent',
            ])
            ->assertSessionHasErrors('model_id');

        $this->actingAs($user)
            ->post('/onboarding', [
                'api_key' => 'inference-token-123',
                'model_id' => '00000000-0000-0000-0000-000000000000',
                'agent_name' => 'My first agent',
            ])
            ->assertSessionHasErrors('model_id');

        $this->assertDatabaseCount('api_keys', 0);
    }
}
