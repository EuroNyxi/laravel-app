<?php

namespace Tests\Feature\Livewire\Admin;

use App\Livewire\Admin\DepartmentsManager;
use App\Models\Department;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class DepartmentsManagerTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(['role' => 'admin']);
    }

    public function test_admin_departments_page_is_only_accessible_to_admins(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('admin.departments'))->assertForbidden();
        $this->actingAs($this->admin)->get(route('admin.departments'))
            ->assertOk()
            ->assertSee('New department');
    }

    public function test_component_rejects_non_admins_on_mount(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user);
        try {
            app(DepartmentsManager::class)->mount();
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
        $component = app(DepartmentsManager::class);

        // The admin check must fire before any model work happens.
        foreach (['createDepartment', 'cancelEditing'] as $action) {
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

    public function test_admin_can_create_a_department_with_a_head(): void
    {
        $head = User::factory()->create();

        Livewire::actingAs($this->admin)
            ->test(DepartmentsManager::class)
            ->set('name', 'Engineering')
            ->set('headId', $head->id)
            ->call('createDepartment')
            ->assertHasNoErrors();

        $department = Department::query()->firstOrFail();

        $this->assertSame('Engineering', $department->name);
        $this->assertTrue($department->head->is($head));
    }

    public function test_department_names_must_be_unique(): void
    {
        Department::create(['name' => 'Engineering']);

        Livewire::actingAs($this->admin)
            ->test(DepartmentsManager::class)
            ->set('name', 'Engineering')
            ->call('createDepartment')
            ->assertHasErrors(['name']);

        $this->assertDatabaseCount('departments', 1);
    }

    public function test_admin_can_rename_and_change_the_head(): void
    {
        $department = Department::create(['name' => 'Engineering']);
        $head = User::factory()->create();

        Livewire::actingAs($this->admin)
            ->test(DepartmentsManager::class)
            ->call('startEditing', $department->id)
            ->set('name', 'Platform')
            ->set('headId', $head->id)
            ->call('updateDepartment')
            ->assertHasNoErrors()
            ->assertSet('editingId', null);

        $department->refresh();

        $this->assertSame('Platform', $department->name);
        $this->assertSame($head->id, $department->head_id);
    }

    public function test_search_filters_by_department_name_and_head_name(): void
    {
        $head = User::factory()->create(['name' => 'Zoe Head']);
        $engineering = Department::create(['name' => 'Engineering', 'head_id' => $head->id]);
        $sales = Department::create(['name' => 'Sales']);

        $component = Livewire::actingAs($this->admin)->test(DepartmentsManager::class);

        $component
            ->set('search', 'Engin')
            ->assertSee('Engineering')
            ->assertDontSee('Sales');

        $component
            ->set('search', 'Zoe')
            ->assertSee('Engineering')
            ->assertDontSee('Sales');

        $component
            ->set('search', 'no-such-department')
            ->assertDontSee('Engineering')
            ->assertDontSee('Sales');
    }

    public function test_search_term_escapes_like_wildcards(): void
    {
        Department::create(['name' => 'Engineering']);

        Livewire::actingAs($this->admin)
            ->test(DepartmentsManager::class)
            ->set('search', '%')
            ->assertOk()
            ->assertDontSee('Engineering');
    }

    public function test_members_can_be_added_and_removed(): void
    {
        $department = Department::create(['name' => 'Engineering']);
        $member = User::factory()->create();

        Livewire::actingAs($this->admin)
            ->test(DepartmentsManager::class)
            ->call('startEditing', $department->id)
            ->set('newMemberId', $member->id)
            ->call('addMember')
            ->assertHasNoErrors();

        $this->assertTrue($department->users()->whereKey($member->id)->exists());

        Livewire::actingAs($this->admin)
            ->test(DepartmentsManager::class)
            ->call('startEditing', $department->id)
            ->call('removeMember', $member->id)
            ->assertHasNoErrors();

        $this->assertFalse($department->users()->whereKey($member->id)->exists());
    }

    public function test_adding_the_same_member_twice_is_idempotent(): void
    {
        $department = Department::create(['name' => 'Engineering']);
        $member = User::factory()->create();

        Livewire::actingAs($this->admin)
            ->test(DepartmentsManager::class)
            ->call('startEditing', $department->id)
            ->set('newMemberId', $member->id)
            ->call('addMember')
            ->set('newMemberId', $member->id)
            ->call('addMember')
            ->assertHasNoErrors();

        $this->assertSame(1, $department->users()->whereKey($member->id)->count());
    }

    public function test_deleting_a_department_detaches_references(): void
    {
        $department = Department::create(['name' => 'Engineering']);
        $member = User::factory()->create();
        $department->users()->attach($member->id);

        Livewire::actingAs($this->admin)
            ->test(DepartmentsManager::class)
            ->call('deleteDepartment', $department->id)
            ->assertHasNoErrors();

        $this->assertDatabaseMissing('departments', ['id' => $department->id]);
        $this->assertDatabaseMissing('department_user', ['department_id' => $department->id]);
    }
}
