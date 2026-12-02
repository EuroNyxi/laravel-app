<?php

namespace App\Livewire\Admin;

use App\Models\ApiKey;
use App\Models\Department;
use App\Models\User;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Component;

class ApiKeysManager extends Component
{
    use AuthorizesRequests;

    public string $search = '';

    #[Locked]
    public ?string $editingId = null;

    public ?string $userId = null;

    public ?string $departmentId = null;

    public function mount(): void
    {
        $this->authorizeAdmin();
        $this->authorize('viewAny', ApiKey::class);
    }

    public function toggleActive(string $keyId): void
    {
        $this->authorizeAdmin();

        $apiKey = ApiKey::findOrFail($keyId);
        $this->authorize('update', $apiKey);

        $apiKey->update(['is_active' => ! $apiKey->is_active]);
    }

    public function deleteKey(string $keyId): void
    {
        $this->authorizeAdmin();

        $apiKey = ApiKey::findOrFail($keyId);
        $this->authorize('delete', $apiKey);

        $apiKey->delete();

        if ($this->editingId === $keyId) {
            $this->cancelEditing();
        }
    }

    public function startEditing(string $keyId): void
    {
        $this->authorizeAdmin();

        $apiKey = ApiKey::findOrFail($keyId);
        $this->authorize('update', $apiKey);

        $this->editingId = $apiKey->id;
        $this->userId = $apiKey->user_id;
        $this->departmentId = $apiKey->department_id;
    }

    public function updateKey(): void
    {
        $this->authorizeAdmin();

        $apiKey = ApiKey::findOrFail($this->editingId ?? '');
        $this->authorize('update', $apiKey);

        $validated = $this->validate([
            'userId' => ['nullable', 'uuid', 'exists:users,id'],
            'departmentId' => ['nullable', 'uuid', 'exists:departments,id'],
        ]);

        $apiKey->update([
            'user_id' => $validated['userId'],
            'department_id' => $validated['departmentId'],
        ]);

        $this->cancelEditing();
    }

    public function cancelEditing(): void
    {
        $this->authorizeAdmin();

        $this->reset('editingId', 'userId', 'departmentId');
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

        $apiKeys = ApiKey::query()
            ->with(['user', 'department'])
            ->when($this->search !== '', function ($query) use ($term): void {
                $query->where(function ($query) use ($term): void {
                    $query->whereHas('user', function ($query) use ($term): void {
                        $query->where('name', 'like', $term);
                    })->orWhereHas('department', function ($query) use ($term): void {
                        $query->where('name', 'like', $term);
                    });
                });
            })
            ->orderByDesc('created_at')
            ->get();

        return view('livewire.admin.api-keys-manager', [
            'apiKeys' => $apiKeys,
            'editing' => $this->editingId === null ? null : ApiKey::find($this->editingId),
            'users' => User::orderBy('name')->get(),
            'departments' => Department::orderBy('name')->get(),
        ]);
    }
}
