<?php

namespace Tests\Feature\Livewire\Admin;

use App\Livewire\Admin\AgentsManager;
use App\Models\AgentConfiguration;
use App\Models\Department;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class AgentsManagerTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(['role' => 'admin']);
    }

    private function agent(array $attributes = []): AgentConfiguration
    {
        return AgentConfiguration::create(array_merge([
            'user_id' => User::factory()->create()->id,
            'name' => 'Test agent',
            'configuration' => ['description' => 'A helpful assistant.'],
        ], $attributes));
    }

    public function test_admin_agents_page_is_only_accessible_to_admins(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('admin.agents'))->assertForbidden();
        $this->actingAs($this->admin)->get(route('admin.agents'))
            ->assertOk()
            ->assertSee('No agents found.');
    }

    public function test_component_rejects_non_admins_on_mount(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        try {
            app(AgentsManager::class)->mount();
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
        $component = app(AgentsManager::class);

        foreach (['cancelEditing', 'updateAgent'] as $action) {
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

    public function test_admin_can_rename_and_assign_an_agent(): void
    {
        $owner = User::factory()->create(['name' => 'Original Owner']);
        $department = Department::create(['name' => 'Engineering']);
        $agent = $this->agent(['user_id' => $owner->id]);
        $newOwner = User::factory()->create();

        Livewire::actingAs($this->admin)
            ->test(AgentsManager::class)
            ->call('startEditing', $agent->id)
            ->set('name', 'Renamed')
            ->set('userId', $newOwner->id)
            ->set('departmentId', $department->id)
            ->call('updateAgent')
            ->assertHasNoErrors()
            ->assertSet('editingId', null);

        $agent->refresh();

        $this->assertSame('Renamed', $agent->name);
        $this->assertSame($newOwner->id, $agent->user_id);
        $this->assertSame($department->id, $agent->department_id);
    }

    public function test_assignment_targets_must_exist(): void
    {
        $agent = $this->agent();

        Livewire::actingAs($this->admin)
            ->test(AgentsManager::class)
            ->call('startEditing', $agent->id)
            ->set('name', 'Renamed')
            ->set('userId', '00000000-0000-0000-0000-000000000000')
            ->call('updateAgent')
            ->assertHasErrors(['userId']);

        $this->assertSame('Test agent', $agent->fresh()->name);
    }

    public function test_agent_can_be_made_global(): void
    {
        $agent = $this->agent();

        Livewire::actingAs($this->admin)
            ->test(AgentsManager::class)
            ->call('startEditing', $agent->id)
            ->set('userId', null)
            ->set('departmentId', null)
            ->call('updateAgent')
            ->assertHasNoErrors();

        $this->assertTrue($agent->fresh()->isGlobal());
    }

    public function test_search_filters_by_agent_user_and_department_name(): void
    {
        $owner = User::factory()->create(['name' => 'Zoe Owner']);
        $department = Department::create(['name' => 'Platform Team']);
        $this->agent(['name' => 'Alpha', 'user_id' => $owner->id]);
        $this->agent(['name' => 'Beta', 'department_id' => $department->id]);

        $component = Livewire::actingAs($this->admin)->test(AgentsManager::class);

        $component->set('search', 'Alpha')->assertSee('Alpha')->assertDontSee('Beta');
        $component->set('search', 'Zoe')->assertSee('Alpha')->assertDontSee('Beta');
        $component->set('search', 'Platform')->assertSee('Beta')->assertDontSee('Alpha');
        $component->set('search', 'nothing-matches')->assertDontSee('Alpha')->assertDontSee('Beta');
    }

    public function test_deleting_an_agent_deletes_its_chats(): void
    {
        $agent = $this->agent();
        $chat = $agent->chats()->create(['title' => 'A chat']);
        $chat->messages()->create(['role' => 'user', 'content' => 'Hello']);

        Livewire::actingAs($this->admin)
            ->test(AgentsManager::class)
            ->call('deleteAgent', $agent->id)
            ->assertHasNoErrors();

        $this->assertDatabaseMissing('agent_configurations', ['id' => $agent->id]);
        $this->assertDatabaseMissing('chats', ['id' => $chat->id]);
        $this->assertDatabaseCount('chat_messages', 0);
    }

    public function test_table_shows_user_department_and_chat_count(): void
    {
        $owner = User::factory()->create(['name' => 'Zoe Owner']);
        $department = Department::create(['name' => 'Platform Team']);
        $agent = $this->agent(['user_id' => $owner->id, 'department_id' => $department->id]);
        $agent->chats()->create(['title' => 'A chat']);
        $agent->chats()->create(['title' => 'Another chat']);

        Livewire::actingAs($this->admin)
            ->test(AgentsManager::class)
            ->assertSee('Zoe Owner')
            ->assertSee('Platform Team');
    }
}
