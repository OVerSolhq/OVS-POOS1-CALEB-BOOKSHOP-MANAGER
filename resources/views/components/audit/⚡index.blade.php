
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


<div class="flex flex-col gap-8">

    {{-- Page heading --}}
    <div class="flex flex-col gap-6 lg:flex-row lg:items-end lg:justify-between">
        <div>
            <p class="text-[0.7rem] font-semibold uppercase tracking-[0.35em] text-gold-400">
                {{ __('Governance') }}
            </p>

            <h1 class="mt-3 font-display text-4xl leading-tight text-zinc-50 sm:text-5xl">
                {{ __('Audit History') }}
            </h1>

            <p class="mt-4 max-w-xl text-sm leading-relaxed text-zinc-400">
                {{ __('Monitor and review activities performed within the bookshop system.') }}
            </p>
        </div>

        <div class="flex flex-wrap gap-4">
            <div class="min-w-32 rounded-xl border border-gold-500/25 bg-gold-500/5 px-5 py-4">
                <div class="text-[0.68rem] font-semibold uppercase tracking-[0.2em] text-zinc-500 dark:text-zinc-400">
                    {{ __('Total activities') }}
                </div>
                <div class="mt-2 font-display text-3xl leading-none text-gold-400">
                    {{ number_format($this->totalActivities) }}
                </div>
            </div>

            <div class="min-w-32 rounded-xl border border-zinc-900/10 bg-white/5 px-5 py-4 dark:border-white/10">
                <div class="text-[0.68rem] font-semibold uppercase tracking-[0.2em] text-zinc-500 dark:text-zinc-400">
                    {{ __('Today') }}
                </div>
                <div class="mt-2 font-display text-3xl leading-none text-zinc-50">
                    {{ number_format($this->todayActivities) }}
                </div>
            </div>
        </div>
    </div>

    {{-- Search and filters --}}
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

    {{-- Activity table --}}
    <flux:card body="flush">
        <flux:card.header>
            <flux:card.heading size="lg">{{ __('Activity Records') }}</flux:card.heading>
            <flux:card.subheading>{{ __('A chronological record of system activities.') }}</flux:card.subheading>
        </flux:card.header>

        <flux:card.body>
            <div class="overflow-x-auto">

                <table class="w-full text-left text-sm">

                    <thead class="border-b border-zinc-900/10 bg-zinc-50/80 dark:border-white/10 dark:bg-white/5">
                        <tr>
                            <th class="px-5 py-3 text-[0.68rem] font-semibold uppercase tracking-[0.18em] text-zinc-500 dark:text-zinc-400">
                                {{ __('User') }}
                            </th>
                            <th class="px-5 py-3 text-[0.68rem] font-semibold uppercase tracking-[0.18em] text-zinc-500 dark:text-zinc-400">
                                {{ __('Action') }}
                            </th>
                            <th class="px-5 py-3 text-[0.68rem] font-semibold uppercase tracking-[0.18em] text-zinc-500 dark:text-zinc-400">
                                {{ __('Affected record') }}
                            </th>
                            <th class="px-5 py-3 text-[0.68rem] font-semibold uppercase tracking-[0.18em] text-zinc-500 dark:text-zinc-400">
                                {{ __('Date') }}
                            </th>
                            <th class="px-5 py-3 text-right text-[0.68rem] font-semibold uppercase tracking-[0.18em] text-zinc-500 dark:text-zinc-400">
                                {{ __('Details') }}
                            </th>
                        </tr>
                    </thead>

                    <tbody class="divide-y divide-zinc-900/5 dark:divide-white/5">

                        @forelse ($this->logs as $log)
                            @php
                                $tone = match (true) {
                                    str_contains($log->action, 'assigned') => 'green',
                                    str_contains($log->action, 'revoked'), str_contains($log->action, 'removed') => 'red',
                                    str_contains($log->action, 'created') => 'sky',
                                    str_contains($log->action, 'updated') => 'amber',
                                    default => 'zinc',
                                };
                            @endphp

                            <tr wire:key="audit-log-{{ $log->id }}" class="transition-colors hover:bg-gold-500/5">

                                <td class="px-5 py-4">
                                    <div class="flex items-center gap-3">
                                        <flux:avatar
                                            :name="$log->user?->name ?? 'System'"
                                            size="sm"
                                            color="auto"
                                            circle
                                        />

                                        <div class="min-w-0">
                                            <div class="truncate font-medium text-zinc-100">
                                                {{ $log->user?->name ?? 'Deleted / System User' }}
                                            </div>
                                            @if ($log->user)
                                                <div class="truncate text-xs text-zinc-500">
                                                    {{ $log->user->email }}
                                                </div>
                                            @endif
                                        </div>
                                    </div>
                                </td>

                                <td class="px-5 py-4">
                                    <flux:badge :color="$tone" variant="soft" size="sm">
                                        {{ $log->action }}
                                    </flux:badge>
                                </td>

                                <td class="px-5 py-4">
                                    @if ($log->auditable_type)
                                        <div class="text-zinc-200">
                                            {{ class_basename($log->auditable_type) }}
                                        </div>
                                        <div class="text-xs text-zinc-500">
                                            ID: {{ $log->auditable_id }}
                                        </div>
                                    @else
                                        <span class="text-zinc-500">
                                            {{ __('No associated record') }}
                                        </span>
                                    @endif
                                </td>

                                <td class="px-5 py-4 whitespace-nowrap">
                                    <div class="text-zinc-200">
                                        {{ $log->created_at?->format('d M Y') }}
                                    </div>
                                    <div class="text-xs text-zinc-500">
                                        {{ $log->created_at?->format('h:i A') }}
                                    </div>
                                </td>

                                <td class="px-5 py-4 text-right">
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
                                <td colspan="5" class="px-5 py-16 text-center">
                                    <div class="flex flex-col items-center gap-2">
                                        <span class="flex size-10 items-center justify-center rounded-full border border-gold-500/30 bg-gold-500/10 text-gold-400">
                                            <flux:icon name="document-text" variant="outline" />
                                        </span>
                                        <div class="font-medium text-zinc-300">
                                            {{ __('No audit records found.') }}
                                        </div>
                                        <div class="text-sm text-zinc-500">
                                            {{ __('Try changing your search or filter.') }}
                                        </div>
                                    </div>
                                </td>
                            </tr>

                        @endforelse

                    </tbody>

                </table>

            </div>
        </flux:card.body>

        {{-- Pagination --}}
        @if ($this->logs->hasPages())
            <flux:card.footer>
                {{ $this->logs->links() }}
            </flux:card.footer>
        @endif
    </flux:card>

    {{-- Selected activity details --}}
    @if ($this->selectedLog)
        <flux:card class="lift">
            <flux:card.header>
                <div class="flex items-start justify-between gap-4">
                    <div>
                        <flux:card.heading size="lg">{{ __('Activity Details') }}</flux:card.heading>
                        <flux:card.subheading>
                            {{ __('Audit record #'.$this->selectedLog->id) }}
                        </flux:card.subheading>
                    </div>

                    <flux:button
                        size="sm"
                        variant="ghost"
                        wire:click="$set('selectedLogId', null)"
                    >
                        {{ __('Close') }}
                    </flux:button>
                </div>
            </flux:card.header>

            <flux:card.body>
                <div class="grid gap-6 sm:grid-cols-2">

                    <div>
                        <flux:text size="sm" class="text-zinc-500">{{ __('Performed by') }}</flux:text>
                        <div class="mt-1 font-medium text-zinc-100">
                            {{ $this->selectedLog->user?->name ?? 'Deleted / System User' }}
                        </div>
                    </div>

                    <div>
                        <flux:text size="sm" class="text-zinc-500">{{ __('Action') }}</flux:text>
                        <div class="mt-1 font-medium text-zinc-100">
                            {{ $this->selectedLog->action }}
                        </div>
                    </div>

                    <div>
                        <flux:text size="sm" class="text-zinc-500">{{ __('IP Address') }}</flux:text>
                        <div class="mt-1 font-medium text-zinc-100">
                            {{ $this->selectedLog->ip_address ?? 'Not recorded' }}
                        </div>
                    </div>

                    <div>
                        <flux:text size="sm" class="text-zinc-500">{{ __('Date and Time') }}</flux:text>
                        <div class="mt-1 font-medium text-zinc-100">
                            {{ $this->selectedLog->created_at?->format('d M Y, h:i:s A') }}
                        </div>
                    </div>

                </div>

                {{-- Previous values --}}
                <div class="mt-8">
                    <flux:heading size="sm">{{ __('Previous Values') }}</flux:heading>

                    <pre class="mt-2 overflow-x-auto rounded-lg border border-zinc-900/10 bg-zinc-50 p-4 text-xs text-zinc-700 dark:border-white/10 dark:bg-black/30 dark:text-zinc-300">{{ json_encode($this->selectedLog->old_values ?? [], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) }}</pre>
                </div>

                {{-- New values --}}
                <div class="mt-6">
                    <flux:heading size="sm">{{ __('New Values') }}</flux:heading>

                    <pre class="mt-2 overflow-x-auto rounded-lg border border-zinc-900/10 bg-zinc-50 p-4 text-xs text-zinc-700 dark:border-white/10 dark:bg-black/30 dark:text-zinc-300">{{ json_encode($this->selectedLog->new_values ?? [], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) }}</pre>
                </div>

                {{-- User agent --}}
                <div class="mt-6">
                    <flux:heading size="sm">{{ __('User Agent') }}</flux:heading>

                    <p class="mt-2 break-all text-sm text-zinc-500">
                        {{ $this->selectedLog->user_agent ?? 'Not recorded' }}
                    </p>
                </div>
            </flux:card.body>
        </flux:card>
    @endif

</div>
