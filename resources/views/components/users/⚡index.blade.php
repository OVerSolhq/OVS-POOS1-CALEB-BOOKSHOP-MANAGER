
<?php

use App\Models\User;
use App\Services\UserManagementService;
use App\Services\UserRoleService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithPagination;

new #[Layout('layouts.app')] class extends Component
{
    use WithPagination;

    public string $search = '';
    public string $roleFilter = '';

    public bool $showCreateForm = false;

    public string $name = '';
    public string $email = '';
    public string $password = '';
    public string $password_confirmation = '';
    public string $role = 'staff';


    public bool $showEditForm = false;

    public ?int $editingUserId = null;

    public string $editName = '';

    public string $editEmail = '';

    public function mount(): void
    {
        Gate::authorize('viewAny', User::class);
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedRoleFilter(): void
    {
        $this->resetPage();
    }

    public function createUser(
        UserManagementService $userService,
        UserRoleService $roleService
    ): void {
        Gate::authorize('create', User::class);

        $canManageRoles = auth()->user()
            ->hasPermission('roles.manage');

        $allowedRoles = $canManageRoles
            ? ['manager', 'staff', 'technical_admin']
            : ['staff'];

        $validated = $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required',
                'email',
                'max:255',
                Rule::unique('users', 'email'),
            ],
            'password' => [
                'required',
                'confirmed',
                Password::defaults(),
            ],
            'role' => [
                'required',
                Rule::in($allowedRoles),
            ],
        ]);

        DB::transaction(function () use (
            $validated,
            $userService,
            $roleService
        ) {
            $user = $userService->create([
                'name' => $validated['name'],
                'email' => $validated['email'],
                'password' => $validated['password'],
            ]);

            $roleService->assign($user, $validated['role']);
        });

        $this->reset([
            'name',
            'email',
            'password',
            'password_confirmation',
        ]);

        $this->role = 'staff';
        $this->showCreateForm = false;
        $this->resetPage();

        session()->flash('status', 'Staff account created successfully.');
    }

    #[Computed]
    public function users()
    {
        return User::query()
            ->with('roles')
            ->when($this->search, function ($query) {
                $query->where(function ($q) {
                    $q->where('name', 'like', '%' . $this->search . '%')
                      ->orWhere('email', 'like', '%' . $this->search . '%');
                });
            })
            ->when($this->roleFilter, function ($query) {
                $query->whereHas('roles', function ($q) {
                    $q->where('roles.name', $this->roleFilter);
                });
            })
            ->latest()
            ->paginate(10);
    }



    public function startEditing(int $userId): void
    {
        $user = User::findOrFail($userId);

        Gate::authorize('update', $user);

        $this->editingUserId = $user->id;
        $this->editName = $user->name;
        $this->editEmail = $user->email;

        $this->resetValidation();

        $this->showEditForm = true;
    }


    public function updateUser(
    UserManagementService $userService
    ): void {
    $user = User::findOrFail($this->editingUserId);

    Gate::authorize('update', $user);

    $validated = $this->validate([
        'editName' => ['required', 'string', 'max:255'],
        'editEmail' => [
            'required',
            'email',
            'max:255',
            Rule::unique('users', 'email')->ignore($user->id),
        ],
    ]);

    $updated = $userService->update($user, [
        'name' => $validated['editName'],
        'email' => $validated['editEmail'],
    ]);

    $this->showEditForm = false;
    $this->reset(['editingUserId', 'editName', 'editEmail']);

    session()->flash(
        'status',
        $updated
            ? 'Staff account updated successfully.'
            : 'No changes were necessary.'
    );
    }

};
?>

<div class="flex flex-col gap-6">

    {{-- Page heading --}}
    <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
        <div>
            <flux:heading size="xl">Staff Management</flux:heading>
            <flux:text class="mt-1">
                Manage staff accounts and view assigned roles.
            </flux:text>
        </div>

        @can('create', App\Models\User::class)
            <flux:button
                wire:click="$set('showCreateForm', true)"
                variant="primary"
                icon="user-plus"
            >
                Add Staff
            </flux:button>
        @endcan
    </div>

    {{-- Success message --}}
    @if (session('status'))
        <flux:callout variant="success">
            {{ session('status') }}
        </flux:callout>
    @endif

    {{-- Create account form --}}
    @if ($showCreateForm)
        <div class="rounded-xl border border-neutral-200 p-5 dark:border-neutral-700">

            <div class="mb-5 flex items-center justify-between">
                <div>
                    <flux:heading size="lg">Create Staff Account</flux:heading>
                    <flux:text class="mt-1">
                        Enter the new account details.
                    </flux:text>
                </div>

                <flux:button
                    variant="ghost"
                    size="sm"
                    icon="x-mark"
                    wire:click="$set('showCreateForm', false)"
                />
            </div>

            <form wire:submit="createUser" class="flex flex-col gap-4">

                <flux:input
                    wire:model="name"
                    label="Full name"
                    placeholder="Enter full name"
                    required
                />

                <flux:input
                    wire:model="email"
                    type="email"
                    label="Email address"
                    placeholder="staff@example.com"
                    required
                />

                <flux:input
                    wire:model="password"
                    type="password"
                    label="Initial password"
                    viewable
                    required
                />

                <flux:input
                    wire:model="password_confirmation"
                    type="password"
                    label="Confirm password"
                    required
                />

                @if (auth()->user()->hasPermission('roles.manage'))
                    <flux:select wire:model="role" label="Assigned role">
                        <flux:select.option value="staff">Staff</flux:select.option>
                        <flux:select.option value="manager">Manager</flux:select.option>
                        <flux:select.option value="technical_admin">
                            Technical Administrator
                        </flux:select.option>
                    </flux:select>
                @else
                    <flux:input
                        label="Assigned role"
                        value="Staff"
                        disabled
                    />
                @endif

                <flux:text size="xs" class="text-neutral-500">
                    New accounts must verify their email before accessing
                    verified application areas.
                </flux:text>

                <div class="flex justify-end gap-2 pt-3">
                    <flux:button
                        type="button"
                        variant="ghost"
                        wire:click="$set('showCreateForm', false)"
                    >
                        Cancel
                    </flux:button>

                    <flux:button
                        type="submit"
                        variant="primary"
                    >
                        Create Account
                    </flux:button>
                </div>

            </form>
        </div>
    @endif


    {{-- Edit staff account form --}}
    @if ($showEditForm)
        <div class="rounded-xl border border-neutral-200 p-5 dark:border-neutral-700">

            <div class="mb-5 flex items-center justify-between">
                <div>
                    <flux:heading size="lg">Edit Staff Account</flux:heading>
                    <flux:text class="mt-1">
                        Update the staff member's account information.
                    </flux:text>
                </div>

                <flux:button
                    variant="ghost"
                    size="sm"
                    icon="x-mark"
                    wire:click="$set('showEditForm', false)"
                />
            </div>

            <form wire:submit="updateUser" class="flex flex-col gap-4">

                <flux:input
                    wire:model="editName"
                    label="Full name"
                    required
                />

                <flux:input
                    wire:model="editEmail"
                    type="email"
                    label="Email address"
                    required
                />

                <flux:text size="xs" class="text-neutral-500">
                    Password and role changes are managed separately.
                </flux:text>

                <div class="flex justify-end gap-2 pt-3">

                    <flux:button
                        type="button"
                        variant="ghost"
                        wire:click="$set('showEditForm', false)"
                    >
                        Cancel
                    </flux:button>

                    <flux:button
                        type="submit"
                        variant="primary"
                    >
                        Save Changes
                    </flux:button>

                </div>

            </form>
        </div>
    @endif


    {{-- Search and role filtering --}}
    <div class="flex flex-col gap-3 sm:flex-row">

        <div class="flex-1">
            <flux:input
                wire:model.live.debounce.300ms="search"
                placeholder="Search by name or email..."
                icon="magnifying-glass"
            />
        </div>

        <div class="sm:w-56">
            <flux:select wire:model.live="roleFilter">
                <flux:select.option value="">All roles</flux:select.option>
                <flux:select.option value="manager">Manager</flux:select.option>
                <flux:select.option value="staff">Staff</flux:select.option>
                <flux:select.option value="technical_admin">
                    Technical Admin
                </flux:select.option>
            </flux:select>
        </div>

    </div>

    {{-- Staff directory --}}
    <div class="overflow-hidden rounded-xl border border-neutral-200 dark:border-neutral-700">

        <div class="overflow-x-auto">
            <table class="w-full text-sm text-left">

                <thead class="bg-neutral-50 dark:bg-neutral-800">
                    <tr>
                        <th class="px-4 py-3 font-medium">Name</th>
                        <th class="px-4 py-3 font-medium">Email</th>
                        <th class="px-4 py-3 font-medium">Role</th>
                        <th class="px-4 py-3 font-medium">Joined</th>
                        <th class="px-4 py-3 font-medium text-right">Actions</th>
                    </tr>
                </thead>

                <tbody class="divide-y divide-neutral-200 dark:divide-neutral-700">

                    @forelse ($this->users as $user)
                        <tr wire:key="user-{{ $user->id }}">

                            <td class="px-4 py-3 font-medium">
                                {{ $user->name }}
                            </td>

                            <td class="px-4 py-3 text-neutral-500">
                                {{ $user->email }}
                            </td>

                            <td class="px-4 py-3">
                                <div class="flex flex-wrap gap-1">
                                    @forelse ($user->roles as $role)
                                        <flux:badge color="blue">
                                            {{ $role->display_name }}
                                        </flux:badge>
                                    @empty
                                        <flux:badge color="zinc">
                                            Unassigned
                                        </flux:badge>
                                    @endforelse
                                </div>
                            </td>

                            <td class="px-4 py-3 text-neutral-500">
                                {{ $user->created_at->format('d M Y') }}
                            </td>

                            <td class="px-4 py-3 text-right">
                                @can('update', $user)
                                    <flux:button
                                        size="sm"
                                        variant="ghost"
                                        icon="pencil"
                                        wire:click="startEditing({{ $user->id }})"
                                    >
                                        Edit
                                    </flux:button>
                                @endcan
                            </td>

                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="px-4 py-8 text-center text-neutral-500">
                                No staff accounts found.
                            </td>
                        </tr>
                    @endforelse

                </tbody>

            </table>
        </div>

        <div class="border-t border-neutral-200 p-4 dark:border-neutral-700">
            {{ $this->users->links() }}
        </div>

    </div>

</div>
