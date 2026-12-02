<?php

namespace App\Livewire\Admin;

use App\Models\AgentConfiguration;
use App\Models\Department;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Component;

class AgentsManager extends Component
{
    public string $search = '';

    #[Locked]
    public ?string $editingId = null;

    public string $name = '';

    public ?string $userId = null;

    public ?string $departmentId = null;

    public function mount(): void
    {
        $this->authorizeAdmin();
    }

    public function startEditing(string $agentId): void
    {
        $this->authorizeAdmin();

        $agent = AgentConfiguration::findOrFail($agentId);

        $this->editingId = $agent->id;
        $this->name = $agent->name;
        $this->userId = $agent->user_id;
        $this->departmentId = $agent->department_id;
    }

    public function updateAgent(): void
    {
        $this->authorizeAdmin();

        $agent = AgentConfiguration::findOrFail($this->editingId ?? '');

        $validated = $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'userId' => ['nullable', 'uuid', 'exists:users,id'],
            'departmentId' => ['nullable', 'uuid', 'exists:departments,id'],
        ]);

        $agent->update([
            'name' => $validated['name'],
            'user_id' => $validated['userId'],
            'department_id' => $validated['departmentId'],
        ]);

        $this->cancelEditing();
    }

    public function cancelEditing(): void
    {
        $this->authorizeAdmin();

        $this->reset('editingId', 'name', 'userId', 'departmentId');
    }

    public function deleteAgent(string $agentId): void
    {
        $this->authorizeAdmin();

        AgentConfiguration::findOrFail($agentId)->delete();

        if ($this->editingId === $agentId) {
            $this->cancelEditing();
        }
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

        $agents = AgentConfiguration::query()
            ->with(['user', 'department'])
            ->withCount('chats')
            ->when($this->search !== '', function ($query) use ($term): void {
                $query->where(function ($query) use ($term): void {
                    $query->where('name', 'like', $term)
                        ->orWhereHas('user', function ($query) use ($term): void {
                            $query->where('name', 'like', $term);
                        })
                        ->orWhereHas('department', function ($query) use ($term): void {
                            $query->where('name', 'like', $term);
                        });
                });
            })
            ->orderBy('name')
            ->get();

        return view('livewire.admin.agents-manager', [
            'agents' => $agents,
            'editing' => $this->editingId === null ? null : AgentConfiguration::find($this->editingId),
            'users' => User::orderBy('name')->get(),
            'departments' => Department::orderBy('name')->get(),
        ]);
    }
}
