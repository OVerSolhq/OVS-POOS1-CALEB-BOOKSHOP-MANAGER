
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

<div class="flex flex-col gap-8">

    {{-- Page heading --}}
    <div class="flex flex-col gap-6 lg:flex-row lg:items-end lg:justify-between">
        <div>
            <p class="text-[0.7rem] font-semibold uppercase tracking-[0.35em] text-gold-400">
                {{ __('People') }}
            </p>

            <h1 class="mt-3 font-display text-4xl leading-tight text-zinc-50 sm:text-5xl">
                {{ __('Staff Management') }}
            </h1>

            <p class="mt-4 max-w-xl text-sm leading-relaxed text-zinc-400">
                {{ __('Manage staff accounts and view assigned roles.') }}
            </p>
        </div>

        @can('create', App\Models\User::class)
            <flux:button
                variant="primary"
                icon="user-plus"
                wire:click="$set('showCreateForm', true)"
            >
                {{ __('Add Staff') }}
            </flux:button>
        @endcan
    </div>

    {{-- Success message --}}
    @if (session('status'))
        <flux:callout variant="success" icon="check-circle">
            {{ session('status') }}
        </flux:callout>
    @endif

    {{-- Create account form --}}
    @if ($showCreateForm)
        <flux:card class="lift">
            <flux:card.header>
                <div class="flex items-start justify-between gap-4">
                    <div>
                        <flux:card.heading size="lg">{{ __('Create Staff Account') }}</flux:card.heading>
                        <flux:card.subheading>{{ __('Enter the new account details.') }}</flux:card.subheading>
                    </div>

                    <flux:button
                        variant="ghost"
                        size="sm"
                        icon="x-mark"
                        square
                        wire:click="$set('showCreateForm', false)"
                    />
                </div>
            </flux:card.header>

            <flux:card.body>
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

                    <flux:text size="sm" class="text-zinc-500">
                        {{ __('New accounts must verify their email before accessing verified application areas.') }}
                    </flux:text>

                    <div class="flex justify-end gap-2 pt-3">
                        <flux:button
                            type="button"
                            variant="ghost"
                            wire:click="$set('showCreateForm', false)"
                        >
                            {{ __('Cancel') }}
                        </flux:button>

                        <flux:button
                            type="submit"
                            variant="primary"
                        >
                            {{ __('Create Account') }}
                        </flux:button>
                    </div>

                </form>
            </flux:card.body>
        </flux:card>
    @endif


    {{-- Edit staff account form --}}
    @if ($showEditForm)
        <flux:card class="lift">
            <flux:card.header>
                <div class="flex items-start justify-between gap-4">
                    <div>
                        <flux:card.heading size="lg">{{ __('Edit Staff Account') }}</flux:card.heading>
                        <flux:card.subheading>{{ __('Update the staff member\'s account information.') }}</flux:card.subheading>
                    </div>

                    <flux:button
                        variant="ghost"
                        size="sm"
                        icon="x-mark"
                        square
                        wire:click="$set('showEditForm', false)"
                    />
                </div>
            </flux:card.header>

            <flux:card.body>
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

                    <flux:text size="sm" class="text-zinc-500">
                        {{ __('Password and role changes are managed separately.') }}
                    </flux:text>

                    <div class="flex justify-end gap-2 pt-3">

                        <flux:button
                            type="button"
                            variant="ghost"
                            wire:click="$set('showEditForm', false)"
                        >
                            {{ __('Cancel') }}
                        </flux:button>

                        <flux:button
                            type="submit"
                            variant="primary"
                        >
                            {{ __('Save Changes') }}
                        </flux:button>

                    </div>

                </form>
            </flux:card.body>
        </flux:card>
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
    <flux:card body="flush">
        <flux:card.body>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">

                    <thead class="border-b border-zinc-900/10 bg-zinc-50/80 dark:border-white/10 dark:bg-white/5">
                        <tr>
                            <th class="px-5 py-3 text-[0.68rem] font-semibold uppercase tracking-[0.18em] text-zinc-500 dark:text-zinc-400">
                                {{ __('Person') }}
                            </th>
                            <th class="px-5 py-3 text-[0.68rem] font-semibold uppercase tracking-[0.18em] text-zinc-500 dark:text-zinc-400">
                                {{ __('Role') }}
                            </th>
                            <th class="px-5 py-3 text-[0.68rem] font-semibold uppercase tracking-[0.18em] text-zinc-500 dark:text-zinc-400">
                                {{ __('Joined') }}
                            </th>
                            <th class="px-5 py-3 text-right text-[0.68rem] font-semibold uppercase tracking-[0.18em] text-zinc-500 dark:text-zinc-400">
                                {{ __('Actions') }}
                            </th>
                        </tr>
                    </thead>

                    <tbody class="divide-y divide-zinc-900/5 dark:divide-white/5">

                        @forelse ($this->users as $user)
                            <tr wire:key="user-{{ $user->id }}" class="transition-colors hover:bg-gold-500/5">

                                <td class="px-5 py-4">
                                    <div class="flex items-center gap-3">
                                        <flux:avatar
                                            :name="$user->name"
                                            size="sm"
                                            color="amber"
                                            circle
                                        />

                                        <div class="min-w-0">
                                            <div class="truncate font-medium text-zinc-100">
                                                {{ $user->name }}
                                            </div>
                                            <div class="truncate text-xs text-zinc-500">
                                                {{ $user->email }}
                                            </div>
                                        </div>
                                    </div>
                                </td>

                                <td class="px-5 py-4">
                                    <div class="flex flex-wrap gap-1">
                                        @forelse ($user->roles as $role)
                                            <flux:badge color="amber" variant="soft" size="sm">
                                                {{ $role->display_name }}
                                            </flux:badge>
                                        @empty
                                            <flux:badge color="zinc" variant="soft" size="sm">
                                                {{ __('Unassigned') }}
                                            </flux:badge>
                                        @endforelse
                                    </div>
                                </td>

                                <td class="px-5 py-4 whitespace-nowrap text-zinc-500">
                                    {{ $user->created_at->format('d M Y') }}
                                </td>

                                <td class="px-5 py-4 text-right">
                                    @can('update', $user)
                                        <flux:button
                                            size="sm"
                                            variant="ghost"
                                            icon="pencil"
                                            wire:click="startEditing({{ $user->id }})"
                                        >
                                            {{ __('Edit') }}
                                        </flux:button>
                                    @endcan
                                </td>

                            </tr>
                        @empty
                            <tr>
                                <td colspan="4" class="px-5 py-14 text-center">
                                    <div class="flex flex-col items-center gap-2">
                                        <span class="flex size-10 items-center justify-center rounded-full border border-gold-500/30 bg-gold-500/10 text-gold-400">
                                            <flux:icon name="users" variant="outline" />
                                        </span>
                                        <div class="font-medium text-zinc-300">
                                            {{ __('No staff accounts found.') }}
                                        </div>
                                        <div class="text-sm text-zinc-500">
                                            {{ __('Try a different search or filter.') }}
                                        </div>
                                    </div>
                                </td>
                            </tr>
                        @endforelse

                    </tbody>

                </table>
            </div>
        </flux:card.body>

        <flux:card.footer>
            {{ $this->users->links() }}
        </flux:card.footer>
    </flux:card>

</div>
