<?php

namespace Tests\Feature;

use App\Models\AgentConfiguration;
use App\Models\AIModel;
use App\Models\ApiKey;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class OnboardingTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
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

    /**
     * @param  array<string, string>  $overrides
     */
    private function postConnection(array $overrides = []): TestResponse
    {
        return $this->actingAs($this->user)->post('/onboarding/models', array_merge([
            'provider' => 'hetzner',
            'api_key' => 'inference-token-123',
        ], $overrides));
    }

    public function test_guests_are_redirected_to_login(): void
    {
        $this->get('/onboarding')->assertRedirect(route('login'));
    }

    public function test_step_one_renders_the_provider_selection(): void
    {
        $this->actingAs($this->user)
            ->get('/onboarding')
            ->assertOk()
            ->assertSee('Hetzner Inference')
            ->assertSee('Mistral AI')
            ->assertSee('https://inference.hetzner.com/v1');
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

    public function test_connection_check_fetches_models_from_the_provider(): void
    {
        Http::fake([
            'inference.hetzner.com/v1/models' => Http::response([
                'data' => [
                    ['id' => 'zai-org/GLM-5.3'],
                    ['id' => 'zai-org/GLM-5.3-Flash'],
                ],
            ]),
        ]);

        $this->postConnection()
            ->assertRedirect(route('onboarding.models'));

        $this->actingAs($this->user)
            ->get('/onboarding/models')
            ->assertOk()
            ->assertSee('zai-org/GLM-5.3')
            ->assertSee('Models loaded from the provider');

        // The API key is parked encrypted in the session, never in the HTML.
        $connection = session('onboarding.connection');

        $this->assertIsArray($connection);
        $this->assertSame('hetzner', $connection['provider']);
        $this->assertSame('https://inference.hetzner.com/v1', $connection['base_url']);
        $this->assertNotSame('inference-token-123', $connection['api_key']);
    }

    public function test_unreachable_model_endpoints_fall_back_to_suggestions(): void
    {
        Http::fake([
            'inference.hetzner.com/v1/models' => Http::response([], 401),
        ]);

        $this->postConnection()
            ->assertRedirect(route('onboarding.models'));

        $this->actingAs($this->user)
            ->get('/onboarding/models')
            ->assertOk()
            ->assertSee('Suggested models')
            ->assertSee('zai-org/GLM-5.3')
            ->assertSee('HTTP 401');
    }

    public function test_custom_providers_require_a_base_url(): void
    {
        $this->postConnection(['provider' => 'custom', 'base_url' => ''])
            ->assertSessionHasErrors('base_url');

        $this->postConnection(['provider' => 'custom', 'base_url' => 'https://llm.example.com/v1'])
            ->assertRedirect(route('onboarding.models'));
    }

    public function test_step_two_requires_a_completed_connection(): void
    {
        $this->actingAs($this->user)
            ->get('/onboarding/models')
            ->assertRedirect(route('onboarding.index'));
    }

    public function test_onboarding_can_be_completed(): void
    {
        Http::fake([
            'inference.hetzner.com/v1/models' => Http::response([
                'data' => [['id' => 'zai-org/GLM-5.3']],
            ]),
        ]);

        $this->postConnection();

        $response = $this->actingAs($this->user)->post('/onboarding', [
            'model_name' => 'zai-org/GLM-5.3',
            'agent_name' => 'My first agent',
        ]);

        $response->assertRedirect(route('dashboard'));

        $this->assertTrue($this->user->hasCompletedOnboarding());

        $this->assertDatabaseHas('api_keys', [
            'user_id' => $this->user->id,
            'is_active' => true,
        ]);

        $this->assertDatabaseHas('agent_configurations', [
            'user_id' => $this->user->id,
            'name' => 'My first agent',
        ]);

        $model = AIModel::query()->where('name', 'zai-org/GLM-5.3')->first();

        $this->assertNotNull($model);
        $this->assertSame('https://inference.hetzner.com/v1/chat/completions', $model->api_endpoint);
        $this->assertTrue($model->is_active);

        $agentConfiguration = $this->user->agentConfigurations()->first();

        $this->assertDatabaseHas('agentconfiguration_ai_model', [
            'agentconfiguration_id' => $agentConfiguration->id,
            'ai_model_id' => $model->id,
            'is_default' => true,
        ]);

        $this->assertFalse((bool) session('onboarding.connection'));
    }

    public function test_the_api_key_is_stored_encrypted(): void
    {
        Http::fake([
            'inference.hetzner.com/v1/models' => Http::response(['data' => []]),
        ]);

        $this->postConnection();

        $this->actingAs($this->user)->post('/onboarding', [
            'model_name' => 'zai-org/GLM-5.3',
            'agent_name' => 'My first agent',
        ]);

        $storedKey = DB::table('api_keys')->where('user_id', $this->user->id)->value('key');

        $this->assertNotSame('inference-token-123', $storedKey);
        $this->assertSame('inference-token-123', $this->user->apiKeys()->first()->key);
    }

    public function test_a_typed_model_name_overrides_the_selection(): void
    {
        Http::fake([
            'inference.hetzner.com/v1/models' => Http::response(['data' => [['id' => 'zai-org/GLM-5.3']]]),
        ]);

        $this->postConnection();

        $this->actingAs($this->user)->post('/onboarding', [
            'model_name' => 'zai-org/GLM-5.3',
            'model_name_custom' => 'my-own-model',
            'agent_name' => 'My first agent',
        ]);

        $this->assertDatabaseHas('ai_models', ['name' => 'my-own-model']);
    }

    public function test_existing_model_records_are_updated_to_the_chosen_endpoint(): void
    {
        $existing = AIModel::create([
            'name' => 'zai-org/GLM-5.3',
            'display_name' => 'GLM 5.3 (old seed)',
            'capabilities' => ['chat'],
            'default_config' => [],
            'api_endpoint' => 'https://old.example.com/v1/chat/completions',
            'is_active' => true,
        ]);

        Http::fake([
            'inference.hetzner.com/v1/models' => Http::response(['data' => [['id' => 'zai-org/GLM-5.3']]]),
        ]);

        $this->postConnection();

        $this->actingAs($this->user)->post('/onboarding', [
            'model_name' => 'zai-org/GLM-5.3',
            'agent_name' => 'My first agent',
        ]);

        $existing->refresh();

        $this->assertSame('https://inference.hetzner.com/v1/chat/completions', $existing->api_endpoint);

        $this->assertDatabaseCount('ai_models', 1);
    }

    public function test_store_without_a_connection_redirects_to_step_one(): void
    {
        $this->actingAs($this->user)
            ->post('/onboarding', [
                'model_name' => 'zai-org/GLM-5.3',
                'agent_name' => 'My first agent',
            ])
            ->assertRedirect(route('onboarding.index'));

        $this->assertDatabaseCount('api_keys', 0);
        $this->assertDatabaseCount('agent_configurations', 0);
    }

    public function test_store_requires_a_model_and_an_agent_name(): void
    {
        Http::fake([
            'inference.hetzner.com/v1/models' => Http::response(['data' => [['id' => 'zai-org/GLM-5.3']]]),
        ]);

        $this->postConnection();

        $this->actingAs($this->user)
            ->post('/onboarding', [])
            ->assertSessionHasErrors(['model_name', 'agent_name']);

        $this->assertDatabaseCount('api_keys', 0);
        $this->assertDatabaseCount('agent_configurations', 0);
    }
}
