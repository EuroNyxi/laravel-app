<?php

namespace Tests\Feature\Livewire\Admin;

use App\Livewire\Admin\ApiKeysManager;
use App\Models\ApiKey;
use App\Models\Department;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class ApiKeysManagerTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(['role' => 'admin']);
    }

    private function key(array $attributes = []): ApiKey
    {
        return ApiKey::create(array_merge([
            'user_id' => User::factory()->create()->id,
            'key' => 'super-secret-key-value-123',
            'is_active' => true,
        ], $attributes));
    }

    public function test_admin_api_keys_page_is_only_accessible_to_admins(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('admin.api-keys'))->assertForbidden();
        $this->actingAs($this->admin)->get(route('admin.api-keys'))
            ->assertOk()
            ->assertSee('No API keys found.');
    }

    public function test_component_rejects_non_admins_on_mount(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        try {
            app(ApiKeysManager::class)->mount();
        } catch (HttpException $exception) {
            $this->assertSame(403, $exception->getStatusCode());

            return;
        }

        $this->fail('mount() did not reject a non-admin.');
    }

    public function test_component_rejects_non_admins_on_every_action(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $component = app(ApiKeysManager::class);

        foreach (['cancelEditing', 'updateKey'] as $action) {
            try {
                $component->{$action}();
            } catch (HttpException $exception) {
                $this->assertSame(403, $exception->getStatusCode());

                continue;
            }

            $this->fail('Action '.$action.' did not reject a non-admin.');
        }

        $this->assertTrue(true);
    }

    public function test_the_plaintext_key_is_never_rendered(): void
    {
        $owner = User::factory()->create(['name' => 'Zoe Owner']);
        $this->key(['user_id' => $owner->id]);

        $this->actingAs($this->admin)
            ->get(route('admin.api-keys'))
            ->assertOk()
            ->assertSee('Zoe Owner')
            ->assertDontSee('super-secret-key-value-123');

        Livewire::actingAs($this->admin)
            ->test(ApiKeysManager::class)
            ->assertDontSee('super-secret-key-value-123');
    }

    public function test_api_key_is_hidden_from_serialization(): void
    {
        $apiKey = $this->key();

        $this->assertArrayNotHasKey('key', $apiKey->toArray());
        $this->assertStringNotContainsString('"key":', $apiKey->toJson());
    }

    public function test_admin_can_toggle_the_active_state(): void
    {
        $apiKey = $this->key();

        Livewire::actingAs($this->admin)
            ->test(ApiKeysManager::class)
            ->call('toggleActive', $apiKey->id)
            ->assertHasNoErrors();

        $this->assertFalse($apiKey->fresh()->is_active);

        Livewire::actingAs($this->admin)
            ->test(ApiKeysManager::class)
            ->call('toggleActive', $apiKey->id)
            ->assertHasNoErrors();

        $this->assertTrue($apiKey->fresh()->is_active);
    }

    public function test_admin_can_assign_a_key_to_a_user_and_department(): void
    {
        $apiKey = $this->key();
        $newOwner = User::factory()->create();
        $department = Department::create(['name' => 'Engineering']);

        Livewire::actingAs($this->admin)
            ->test(ApiKeysManager::class)
            ->call('startEditing', $apiKey->id)
            ->set('userId', $newOwner->id)
            ->set('departmentId', $department->id)
            ->call('updateKey')
            ->assertHasNoErrors()
            ->assertSet('editingId', null);

        $apiKey->refresh();

        $this->assertSame($newOwner->id, $apiKey->user_id);
        $this->assertSame($department->id, $apiKey->department_id);
    }

    public function test_assignment_targets_must_exist(): void
    {
        $apiKey = $this->key();

        Livewire::actingAs($this->admin)
            ->test(ApiKeysManager::class)
            ->call('startEditing', $apiKey->id)
            ->set('userId', '00000000-0000-0000-0000-000000000000')
            ->call('updateKey')
            ->assertHasErrors(['userId']);
    }

    public function test_admin_can_delete_a_key(): void
    {
        $apiKey = $this->key();

        Livewire::actingAs($this->admin)
            ->test(ApiKeysManager::class)
            ->call('deleteKey', $apiKey->id)
            ->assertHasNoErrors();

        $this->assertDatabaseMissing('api_keys', ['id' => $apiKey->id]);
    }

    public function test_search_filters_by_user_and_department_name(): void
    {
        $owner = User::factory()->create(['name' => 'Zoe Owner']);
        $department = Department::create(['name' => 'Platform Team']);
        $this->key(['user_id' => $owner->id]);
        $this->key(['department_id' => $department->id, 'user_id' => null]);
        $this->key();

        $component = Livewire::actingAs($this->admin)->test(ApiKeysManager::class);

        $component->set('search', 'Zoe')->assertDontSee('Platform Team');
        $component->set('search', 'Platform')->assertSee('Platform Team')->assertDontSee('Zoe Owner');
        $component->set('search', 'nothing-matches')->assertDontSee('Zoe Owner')->assertDontSee('Platform Team');
    }
}
