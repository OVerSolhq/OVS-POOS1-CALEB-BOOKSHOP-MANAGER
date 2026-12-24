<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-screen bg-white antialiased dark:bg-ink dark:bg-lantern">
        <flux:sidebar sticky collapsible="mobile" class="border-e border-zinc-200 bg-zinc-50 dark:border-gold-900/25 dark:bg-ink">

            {{-- Brand --}}
            <flux:sidebar.header>
                <x-app-logo :sidebar="true" href="{{ route('dashboard') }}" wire:navigate />
                <flux:sidebar.collapse class="lg:hidden" />
            </flux:sidebar.header>

            {{-- Primary navigation --}}
            <flux:sidebar.nav class="gap-6">

                <flux:sidebar.group :heading="__('Overview')">
                    <flux:sidebar.item icon="home" :href="route('dashboard')" :current="request()->routeIs('dashboard')" wire:navigate>
                        {{ __('Dashboard') }}
                    </flux:sidebar.item>
                </flux:sidebar.group>

                @can('viewAny', App\Models\Product::class)
                    <flux:sidebar.group :heading="__('Catalogue')">
                        <flux:sidebar.item icon="book-open" :href="route('catalogue.products.index')" :current="request()->routeIs('catalogue.products.index')" wire:navigate>
                            {{ __('Products') }}
                        </flux:sidebar.item>

                        <flux:sidebar.item icon="tag" :href="route('catalogue.categories.index')" :current="request()->routeIs('catalogue.categories.index')" wire:navigate>
                            {{ __('Categories') }}
                        </flux:sidebar.item>
                    </flux:sidebar.group>
                @endcan

                @can('viewAny', App\Models\StockMovement::class)
                    <flux:sidebar.group :heading="__('Inventory')">
                        <flux:sidebar.item icon="archive-box" :href="route('inventory.stock.index')" :current="request()->routeIs('inventory.stock.index')" wire:navigate>
                            {{ __('Stock on hand') }}
                        </flux:sidebar.item>

                        <flux:sidebar.item icon="document-text" :href="route('inventory.movements.index')" :current="request()->routeIs('inventory.movements.index')" wire:navigate>
                            {{ __('Stock ledger') }}
                        </flux:sidebar.item>
                    </flux:sidebar.group>
                @endcan

                @can('viewAny', App\Models\Reservation::class)
                    <flux:sidebar.group :heading="__('Reservations')">
                        <flux:sidebar.item icon="hand-raised" :href="route('reservations.index')" :current="request()->routeIs('reservations.index')" wire:navigate>
                            {{ __('Holds') }}
                        </flux:sidebar.item>
                    </flux:sidebar.group>
                @endcan

                @can('viewAny', App\Models\Sale::class)
                    <flux:sidebar.group :heading="__('Sales')">
                        <flux:sidebar.item icon="receipt-percent" :href="route('sales.index')" :current="request()->routeIs('sales.index')" wire:navigate>
                            {{ __('Sales') }}
                        </flux:sidebar.item>
                    </flux:sidebar.group>
                @endcan

                @can('viewAny', App\Models\User::class)
                    <flux:sidebar.group :heading="__('People')">
                        <flux:sidebar.item icon="user-group" :href="route('users.index')" :current="request()->routeIs('users.index')" wire:navigate>
                            {{ __('Staff Accounts') }}
                        </flux:sidebar.item>
                    </flux:sidebar.group>
                @endcan

                @can('viewAny', App\Models\AuditLog::class)
                    <flux:sidebar.group :heading="__('Governance')">
                        <flux:sidebar.item icon="shield-check" :href="route('audit-logs.index')" :current="request()->routeIs('audit-logs.index')" wire:navigate>
                            {{ __('Audit History') }}
                        </flux:sidebar.item>
                    </flux:sidebar.group>
                @endcan

            </flux:sidebar.nav>

            <flux:spacer />

            {{-- Footer --}}
            <flux:sidebar.nav>
                <flux:sidebar.item icon="cog" :href="route('profile.edit')" :current="request()->routeIs('profile.edit')" wire:navigate>
                    {{ __('Settings') }}
                </flux:sidebar.item>
            </flux:sidebar.nav>

            <x-desktop-user-menu class="hidden lg:block" :name="auth()->user()->name ?? 'Guest'" />
        </flux:sidebar>

        {{-- Top bar --}}
        <flux:header container class="border-b border-zinc-200 bg-zinc-50/80 backdrop-blur dark:border-gold-900/25 dark:bg-ink">
            <flux:sidebar.toggle class="lg:hidden" icon="bars-2" inset="left" />

            <x-app-logo class="lg:hidden" href="{{ route('dashboard') }}" wire:navigate />

            @php
                $heading = match (true) {
                    request()->routeIs('catalogue.products.index') => __('Products'),
                    request()->routeIs('catalogue.categories.index') => __('Categories'),
                    request()->routeIs('inventory.stock.index') => __('Stock on hand'),
                    request()->routeIs('inventory.movements.index') => __('Stock ledger'),
                    request()->routeIs('reservations.index') => __('Reservations'),
                    request()->routeIs('sales.index') => __('Sales'),
                    request()->routeIs('users.index') => __('Staff Accounts'),
                    request()->routeIs('audit-logs.index') => __('Audit History'),
                    request()->routeIs('dashboard') => __('Dashboard'),
                    default => config('app.name'),
                };
            @endphp

            <flux:heading size="sm" class="hidden lg:block text-zinc-500 dark:text-zinc-400">
                {{ $heading }}
            </flux:heading>

            <flux:spacer />

            <flux:navbar class="me-1.5 space-x-0.5 rtl:space-x-reverse py-0!">
                <flux:tooltip :content="__('Search')" position="bottom">
                    <flux:navbar.item class="!h-10 [&>div>svg]:size-5" icon="magnifying-glass" href="#" :label="__('Search')" />
                </flux:tooltip>
            </flux:navbar>

            <x-desktop-user-menu class="lg:hidden" :name="auth()->user()->name ?? 'Guest'" />
        </flux:header>

        {{ $slot }}

        @persist('toast')
            <flux:toast.group>
                <flux:toast />
            </flux:toast.group>
        @endpersist

        @fluxScripts
    </body>
</html>
