
<?php

use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

new #[Layout('layouts.app')]
    #[Title('Audit History')]
    class extends Component
{
    use WithPagination;

    public string $search = '';

    public string $actionFilter = '';

    #[Locked]
    public ?int $selectedLogId = null;

    /**
     * Authorize access on every Livewire request.
     */
    public function boot(): void
    {
        Gate::authorize('viewAny', AuditLog::class);
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function updatingActionFilter(): void
    {
        $this->resetPage();
    }

    /**
     * Display or hide an audit record's details.
     */
    public function showDetails(int $auditLogId): void
    {
        $auditLog = AuditLog::findOrFail($auditLogId);

        Gate::authorize('view', $auditLog);

        $this->selectedLogId =
            $this->selectedLogId === $auditLog->id
                ? null
                : $auditLog->id;
    }

    /**
     * Retrieve filtered audit records.
     */
    #[Computed]
    public function logs()
    {
        $query = AuditLog::query()
            ->with('user')
            ->latest();

        if (trim($this->search) !== '') {
            $search = '%' . mb_strtolower(trim($this->search)) . '%';

            $query->where(function (Builder $query) use ($search) {
                $query->whereRaw('LOWER(action) LIKE ?', [$search])
                    ->orWhereRaw('LOWER(auditable_type) LIKE ?', [$search])
                    ->orWhereHas('user', function (Builder $userQuery) use ($search) {
                        $userQuery->whereRaw('LOWER(name) LIKE ?', [$search])
                            ->orWhereRaw('LOWER(email) LIKE ?', [$search]);
                    });
            });
        }

        if ($this->actionFilter !== '') {
            $query->where('action', $this->actionFilter);
        }

        return $query->paginate(15);
    }

    #[Computed]
    public function totalActivities(): int
    {
        return AuditLog::count();
    }

    #[Computed]
    public function todayActivities(): int
    {
        return AuditLog::whereDate('created_at', today())->count();
    }

    #[Computed]
    public function actions()
    {
        return AuditLog::query()
            ->select('action')
            ->distinct()
            ->orderBy('action')
            ->pluck('action');
    }

    #[Computed]
    public function selectedLog(): ?AuditLog
    {
        if (! $this->selectedLogId) {
            return null;
        }

        $log = AuditLog::with('user')->find($this->selectedLogId);

        if ($log) {
            Gate::authorize('view', $log);
        }

        return $log;
    }
};
?>


<div class="flex flex-col gap-6">

    {{-- Page heading --}}
    <div>
        <flux:heading size="xl">Audit History</flux:heading>
        <flux:subheading>
            Monitor and review activities performed within the bookshop system.
        </flux:subheading>
    </div>

    {{-- Summary cards --}}
    <div class="grid gap-4 sm:grid-cols-2">

        <div class="rounded-xl border border-neutral-200 bg-white p-5 dark:border-neutral-700 dark:bg-neutral-900">
            <flux:text class="text-sm text-neutral-500">
                Total Activities
            </flux:text>

            <div class="mt-2 text-3xl font-semibold">
                {{ number_format($this->totalActivities) }}
            </div>
        </div>

        <div class="rounded-xl border border-neutral-200 bg-white p-5 dark:border-neutral-700 dark:bg-neutral-900">
            <flux:text class="text-sm text-neutral-500">
                Activities Today
            </flux:text>

            <div class="mt-2 text-3xl font-semibold">
                {{ number_format($this->todayActivities) }}
            </div>
        </div>

    </div>

    {{-- Search and filters --}}
    <div class="rounded-xl border border-neutral-200 bg-white p-5 dark:border-neutral-700 dark:bg-neutral-900">

        <div class="grid gap-4 sm:grid-cols-2">

            <div>
                <flux:input
                    wire:model.live.debounce.400ms="search"
                    placeholder="Search user, email or activity..."
                    icon="magnifying-glass"
                    label="Search activities"
                />
            </div>

            <div>
                <flux:field>
                    <flux:label>Filter by action</flux:label>

                    <flux:select wire:model.live="actionFilter">
                        <option value="">All activities</option>

                        @foreach ($this->actions as $action)
                            <option value="{{ $action }}">
                                {{ $action }}
                            </option>
                        @endforeach

                    </flux:select>
                </flux:field>
            </div>

        </div>

    </div>

    {{-- Activity table --}}
    <div class="overflow-hidden rounded-xl border border-neutral-200 bg-white dark:border-neutral-700 dark:bg-neutral-900">

        <div class="border-b border-neutral-200 p-5 dark:border-neutral-700">
            <flux:heading size="lg">Activity Records</flux:heading>

            <flux:text class="mt-1 text-sm text-neutral-500">
                A chronological record of system activities.
            </flux:text>
        </div>

        <div class="overflow-x-auto">

            <table class="w-full text-left text-sm">

                <thead class="bg-neutral-50 text-neutral-600 dark:bg-neutral-800 dark:text-neutral-300">
                    <tr>
                        <th class="px-5 py-3 font-medium">User</th>
                        <th class="px-5 py-3 font-medium">Action</th>
                        <th class="px-5 py-3 font-medium">Affected Record</th>
                        <th class="px-5 py-3 font-medium">Date</th>
                        <th class="px-5 py-3 font-medium">Details</th>
                    </tr>
                </thead>

                <tbody class="divide-y divide-neutral-200 dark:divide-neutral-700">

                    @forelse ($this->logs as $log)

                        <tr wire:key="audit-log-{{ $log->id }}"
                            class="hover:bg-neutral-50 dark:hover:bg-neutral-800/50">

                            <td class="px-5 py-4">
                                <div class="font-medium">
                                    {{ $log->user?->name ?? 'Deleted / System User' }}
                                </div>

                                @if ($log->user)
                                    <div class="text-xs text-neutral-500">
                                        {{ $log->user->email }}
                                    </div>
                                @endif
                            </td>

                            <td class="px-5 py-4">
                                <span class="inline-flex rounded-md bg-blue-50 px-2 py-1 text-xs font-medium text-blue-700 dark:bg-blue-900/30 dark:text-blue-300">
                                    {{ $log->action }}
                                </span>
                            </td>

                            <td class="px-5 py-4">
                                @if ($log->auditable_type)
                                    <div>
                                        {{ class_basename($log->auditable_type) }}
                                    </div>
                                    <div class="text-xs text-neutral-500">
                                        ID: {{ $log->auditable_id }}
                                    </div>
                                @else
                                    <span class="text-neutral-400">
                                        No associated record
                                    </span>
                                @endif
                            </td>

                            <td class="px-5 py-4 whitespace-nowrap">
                                {{ $log->created_at?->format('d M Y') }}
                                <div class="text-xs text-neutral-500">
                                    {{ $log->created_at?->format('h:i A') }}
                                </div>
                            </td>

                            <td class="px-5 py-4">
                                <flux:button
                                    size="sm"
                                    variant="ghost"
                                    wire:click="showDetails({{ $log->id }})"
                                >
                                    {{ $selectedLogId === $log->id ? 'Hide' : 'View' }}
                                </flux:button>
                            </td>

                        </tr>

                    @empty

                        <tr>
                            <td colspan="5" class="px-5 py-12 text-center">
                                <div class="font-medium text-neutral-600 dark:text-neutral-300">
                                    No audit records found.
                                </div>

                                <div class="mt-1 text-sm text-neutral-500">
                                    Try changing your search or filter.
                                </div>
                            </td>
                        </tr>

                    @endforelse

                </tbody>

            </table>

        </div>

        {{-- Pagination --}}
        @if ($this->logs->hasPages())
            <div class="border-t border-neutral-200 p-4 dark:border-neutral-700">
                {{ $this->logs->links() }}
            </div>
        @endif

    </div>

    {{-- Selected activity details --}}
    @if ($this->selectedLog)

        <div class="rounded-xl border border-neutral-200 bg-white p-5 dark:border-neutral-700 dark:bg-neutral-900">

            <div class="mb-5 flex items-center justify-between gap-3">
                <div>
                    <flux:heading size="lg">Activity Details</flux:heading>

                    <flux:text class="text-sm text-neutral-500">
                        Audit record #{{ $this->selectedLog->id }}
                    </flux:text>
                </div>

                <flux:button
                    size="sm"
                    variant="ghost"
                    wire:click="$set('selectedLogId', null)"
                >
                    Close
                </flux:button>
            </div>

            <div class="grid gap-4 sm:grid-cols-2">

                <div>
                    <flux:text class="text-xs text-neutral-500">Performed by</flux:text>
                    <div class="mt-1 font-medium">
                        {{ $this->selectedLog->user?->name ?? 'Deleted / System User' }}
                    </div>
                </div>

                <div>
                    <flux:text class="text-xs text-neutral-500">Action</flux:text>
                    <div class="mt-1 font-medium">
                        {{ $this->selectedLog->action }}
                    </div>
                </div>

                <div>
                    <flux:text class="text-xs text-neutral-500">IP Address</flux:text>
                    <div class="mt-1 font-medium">
                        {{ $this->selectedLog->ip_address ?? 'Not recorded' }}
                    </div>
                </div>

                <div>
                    <flux:text class="text-xs text-neutral-500">Date and Time</flux:text>
                    <div class="mt-1 font-medium">
                        {{ $this->selectedLog->created_at?->format('d M Y, h:i:s A') }}
                    </div>
                </div>

            </div>

            {{-- Previous values --}}
            <div class="mt-6">
                <flux:heading size="sm">Previous Values</flux:heading>

                <pre class="mt-2 overflow-x-auto rounded-lg bg-neutral-100 p-4 text-xs dark:bg-neutral-800">{{ json_encode($this->selectedLog->old_values ?? [], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) }}</pre>
            </div>

            {{-- New values --}}
            <div class="mt-5">
                <flux:heading size="sm">New Values</flux:heading>

                <pre class="mt-2 overflow-x-auto rounded-lg bg-neutral-100 p-4 text-xs dark:bg-neutral-800">{{ json_encode($this->selectedLog->new_values ?? [], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) }}</pre>
            </div>

            {{-- User agent --}}
            <div class="mt-5">
                <flux:heading size="sm">User Agent</flux:heading>

                <p class="mt-2 break-all text-sm text-neutral-500">
                    {{ $this->selectedLog->user_agent ?? 'Not recorded' }}
                </p>
            </div>

        </div>

    @endif

</div>
