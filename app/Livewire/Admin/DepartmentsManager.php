<?php

namespace App\Livewire\Admin;

use App\Models\Department;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Component;

class DepartmentsManager extends Component
{
    public string $search = '';

    #[Locked]
    public ?string $editingId = null;

    public string $name = '';

    public ?string $headId = null;

    public ?string $newMemberId = null;

    public function mount(): void
    {
        $this->authorizeAdmin();
    }

    public function createDepartment(): void
    {
        $this->authorizeAdmin();

        $validated = $this->validate([
            'name' => ['required', 'string', 'max:255', 'unique:departments,name'],
            'headId' => ['nullable', 'uuid', 'exists:users,id'],
        ]);

        Department::create([
            'name' => $validated['name'],
            'head_id' => $validated['headId'],
        ]);

        $this->reset('name', 'headId');
    }

    public function startEditing(string $departmentId): void
    {
        $this->authorizeAdmin();

        $department = Department::findOrFail($departmentId);

        $this->editingId = $department->id;
        $this->name = $department->name;
        $this->headId = $department->head_id;
        $this->newMemberId = null;
    }

    public function updateDepartment(): void
    {
        $this->authorizeAdmin();

        $department = Department::findOrFail($this->editingId ?? '');

        $validated = $this->validate([
            'name' => ['required', 'string', 'max:255', Rule::unique('departments', 'name')->ignore($department->id)],
            'headId' => ['nullable', 'uuid', 'exists:users,id'],
        ]);

        $department->update([
            'name' => $validated['name'],
            'head_id' => $validated['headId'],
        ]);

        $this->cancelEditing();
    }

    public function cancelEditing(): void
    {
        $this->authorizeAdmin();

        $this->reset('editingId', 'name', 'headId', 'newMemberId');
    }

    public function deleteDepartment(string $departmentId): void
    {
        $this->authorizeAdmin();

        Department::findOrFail($departmentId)->delete();

        if ($this->editingId === $departmentId) {
            $this->cancelEditing();
        }
    }

    public function addMember(): void
    {
        $this->authorizeAdmin();

        $department = Department::findOrFail($this->editingId ?? '');

        $validated = $this->validate([
            'newMemberId' => ['required', 'uuid', 'exists:users,id'],
        ]);

        $department->users()->syncWithoutDetaching([$validated['newMemberId']]);

        $this->reset('newMemberId');
    }

    public function removeMember(string $userId): void
    {
        $this->authorizeAdmin();

        Department::findOrFail($this->editingId ?? '')->users()->detach($userId);
    }

    /**
     * The admin check is enforced on every action, not only in mount():
     * Livewire update requests hydrate an existing component state and do
     * not pass through the route middleware again.
     */
    private function authorizeAdmin(): void
    {
        abort_unless(Auth::user()?->isAdmin() === true, 403);
    }

    public function render()
    {
        $this->authorizeAdmin();

        $term = '%'.str_replace(['%', '_'], ['\%', '\_'], $this->search).'%';

        $departments = Department::query()
            ->with('head')
            ->withCount('users')
            ->when($this->search !== '', function ($query) use ($term): void {
                $query->where(function ($query) use ($term): void {
                    $query->where('name', 'like', $term)
                        ->orWhereHas('head', function ($query) use ($term): void {
                            $query->where('name', 'like', $term);
                        });
                });
            })
            ->orderBy('name')
            ->get();

        return view('livewire.admin.departments-manager', [
            'departments' => $departments,
            'editing' => $this->editingId === null ? null : Department::with('users')->find($this->editingId),
            'users' => User::orderBy('name')->get(),
        ]);
    }
}
