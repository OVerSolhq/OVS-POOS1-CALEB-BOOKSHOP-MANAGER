@php
    $user = auth()->user();

    $greeting = match (true) {
        (int) now()->hour < 12 => 'Good morning',
        (int) now()->hour < 18 => 'Good afternoon',
        default => 'Good evening',
    };

    $stats = [
        [
            'label' => __('Staff accounts'),
            'value' => $this->staffCount,
            'icon' => 'users',
            'meta' => number_format($this->assignedCount).' hold a role',
            'href' => $user->can('viewAny', App\Models\User::class) ? route('users.index') : null,
        ],
        [
            'label' => __('Roles'),
            'value' => $this->roleCount,
            'icon' => 'shield-check',
            'meta' => number_format($this->permissionCount).' permissions defined',
            'href' => null,
        ],
        [
            'label' => __('Permission modules'),
            'value' => $this->moduleCount,
            'icon' => 'key',
            'meta' => number_format($this->permissionCount).' permissions in total',
            'href' => null,
        ],
        [
            'label' => __('Audit records'),
            'value' => $this->auditCount,
            'icon' => 'document-text',
            'meta' => number_format($this->auditTodayCount).' recorded today',
            'href' => $user->can('viewAny', App\Models\AuditLog::class) ? route('audit-logs.index') : null,
        ],
    ];

    $largestRole = max(1, (int) $this->rolesWithCounts->max('users_count'));
@endphp

<div class="flex flex-col gap-8">

    {{-- Hero --}}
    <section class="relative isolate overflow-hidden rounded-2xl border border-gold-900/50 bg-ink bg-lantern px-6 py-8 shadow-2xl shadow-black/50 sm:px-10 sm:py-12">
        <div aria-hidden="true" class="pointer-events-none absolute -right-28 -top-36 size-[26rem] rounded-full border border-gold-500/15"></div>
        <div aria-hidden="true" class="pointer-events-none absolute -right-16 -top-24 size-[18rem] rounded-full border border-gold-500/20"></div>
        <div aria-hidden="true" class="pointer-events-none absolute -right-6 -top-14 size-[11rem] rounded-full bg-gold-400/10 blur-2xl"></div>
        <div aria-hidden="true" class="pointer-events-none absolute inset-x-0 bottom-0 h-px bg-linear-to-r from-transparent via-gold-500/60 to-transparent"></div>

        <div class="relative flex flex-col gap-10 lg:flex-row lg:items-end lg:justify-between">
            <div class="max-w-2xl">
                <p class="text-[0.7rem] font-semibold uppercase tracking-[0.35em] text-gold-400">
                    {{ config('app.name') }} &middot; Administration
                </p>

                <h1 class="mt-5 font-display text-4xl leading-[1.08] text-zinc-50 sm:text-5xl">
                    <span class="text-foil">{{ $greeting }},</span>
                    <span class="text-zinc-100">{{ $user->name }}</span>
                </h1>

                <p class="mt-5 max-w-xl text-sm leading-relaxed text-zinc-400">
                    The shop is open and the ledger is current &mdash;
                    {{ number_format($this->staffCount) }} staff
                    {{ $this->staffCount === 1 ? 'account sits' : 'accounts sit' }} on the books,
                    {{ number_format($this->roleCount) }} roles are in force, and
                    {{ number_format($this->auditCount) }} activities have been recorded.
                </p>

                <div class="mt-7 flex flex-wrap items-center gap-2">
                    @forelse ($user->roles as $role)
                        <flux:badge color="amber" variant="soft" size="sm" icon="shield-check">
                            {{ $role->display_name }}
                        </flux:badge>
                    @empty
                        <flux:badge color="zinc" variant="soft" size="sm">
                            {{ __('No role assigned') }}
                        </flux:badge>
                    @endforelse
                </div>
            </div>

            <div class="flex flex-wrap gap-3">
                @can('create', App\Models\User::class)
                    <flux:button variant="primary" icon="user-plus" :href="route('users.index')" wire:navigate>
                        {{ __('Add staff account') }}
                    </flux:button>
                @endcan

                @can('viewAny', App\Models\AuditLog::class)
                    <flux:button variant="outline" color="amber" icon="shield-check" :href="route('audit-logs.index')" wire:navigate>
                        {{ __('Audit history') }}
                    </flux:button>
                @endcan
            </div>
        </div>
    </section>

    {{-- Stat tiles --}}
    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        @foreach ($stats as $stat)
            <flux:card class="lift">
                <flux:card.body>
                    <div class="flex items-start justify-between gap-4">
                        <div>
                            <p class="text-[0.68rem] font-semibold uppercase tracking-[0.2em] text-zinc-500 dark:text-zinc-400">
                                {{ $stat['label'] }}
                            </p>

                            <p class="mt-3 font-display text-4xl leading-none text-zinc-50">
                                {{ number_format($stat['value']) }}
                            </p>

                            <p class="mt-3 text-xs text-zinc-500">{{ $stat['meta'] }}</p>
                        </div>

                        <span class="flex size-11 shrink-0 items-center justify-center rounded-full border border-gold-500/30 bg-gold-500/10 text-gold-400">
                            <flux:icon :name="$stat['icon']" variant="outline" />
                        </span>
                    </div>

                    @if ($stat['href'])
                        <flux:link
                            :href="$stat['href']"
                            class="mt-5 inline-flex items-center gap-1.5 text-xs font-semibold uppercase tracking-[0.15em] text-gold-400 transition hover:text-gold-300"
                            wire:navigate
                        >
                            {{ __('Open') }}
                            <flux:icon name="arrow-right" variant="micro" />
                        </flux:link>
                    @endif
                </flux:card.body>
            </flux:card>
        @endforeach
    </div>

    {{-- Roles and recent activity --}}
    <div class="grid gap-6 lg:grid-cols-5">

        <flux:card class="lg:col-span-2">
            <flux:card.header>
                <flux:card.heading size="lg">{{ __('Roles in the system') }}</flux:card.heading>
                <flux:card.subheading>{{ __('How staff accounts are spread across each role.') }}</flux:card.subheading>
            </flux:card.header>

            <flux:card.body>
                <ul class="flex flex-col gap-6">
                    @forelse ($this->rolesWithCounts as $role)
                        <li>
                            <div class="flex items-baseline justify-between gap-3">
                                <span class="text-sm font-medium text-zinc-100">{{ $role->display_name }}</span>
                                <span class="font-display text-xl text-gold-400">{{ $role->users_count }}</span>
                            </div>

                            <flux:progress
                                class="mt-3"
                                :value="round($role->users_count / $largestRole * 100)"
                            />

                            <p class="mt-2 text-xs text-zinc-500">
                                {{ $role->permissions_count }}
                                {{ $role->permissions_count === 1 ? 'permission' : 'permissions' }}
                            </p>
                        </li>
                    @empty
                        <li class="text-sm text-zinc-500">{{ __('No roles have been defined yet.') }}</li>
                    @endforelse
                </ul>
            </flux:card.body>
        </flux:card>

        <flux:card class="lg:col-span-3">
            <flux:card.header>
                <flux:card.heading size="lg">{{ __('Recent activity') }}</flux:card.heading>
                <flux:card.subheading>{{ __('The latest entries in the audit ledger.') }}</flux:card.subheading>
            </flux:card.header>

            <flux:card.body>
                <ul class="flex flex-col divide-y divide-zinc-900/5 dark:divide-white/5">
                    @forelse ($this->recentActivity as $log)
                        @php
                            $tone = match (true) {
                                str_contains($log->action, 'assigned') => 'green',
                                str_contains($log->action, 'revoked'), str_contains($log->action, 'removed') => 'red',
                                str_contains($log->action, 'created') => 'sky',
                                str_contains($log->action, 'updated') => 'amber',
                                default => 'zinc',
                            };
                        @endphp

                        <li class="flex items-start gap-4 py-4 first:pt-0 last:pb-0">
                            <flux:avatar :name="$log->user?->name ?? 'System'" size="sm" color="auto" />

                            <div class="min-w-0 flex-1">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="text-sm font-medium text-zinc-100">
                                        {{ $log->user?->name ?? __('System user') }}
                                    </span>

                                    <flux:badge :color="$tone" variant="soft" size="sm">
                                        {{ $log->action }}
                                    </flux:badge>
                                </div>

                                <p class="mt-1 text-xs text-zinc-500">
                                    {{ $log->auditable_type
                                        ? class_basename($log->auditable_type).' #'.$log->auditable_id
                                        : __('No associated record') }}
                                    &middot; {{ $log->created_at?->diffForHumans() }}
                                </p>
                            </div>
                        </li>
                    @empty
                        <li class="py-6 text-sm text-zinc-500">{{ __('Nothing has been recorded yet.') }}</li>
                    @endforelse
                </ul>
            </flux:card.body>

            @if ($user->can('viewAny', App\Models\AuditLog::class))
                <flux:card.footer>
                    <flux:link
                        :href="route('audit-logs.index')"
                        class="inline-flex items-center gap-1.5 text-xs font-semibold uppercase tracking-[0.15em] text-gold-400 transition hover:text-gold-300"
                        wire:navigate
                    >
                        {{ __('Full audit history') }}
                        <flux:icon name="arrow-right" variant="micro" />
                    </flux:link>
                </flux:card.footer>
            @endif
        </flux:card>
    </div>
</div>
