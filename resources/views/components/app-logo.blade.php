@props([
    'sidebar' => false,
])

@if($sidebar)
    <flux:sidebar.brand :name="config('app.name')" {{ $attributes }}>
        <x-slot name="logo" class="flex aspect-square size-9 items-center justify-center rounded-lg bg-linear-to-br from-gold-300 via-gold-500 to-gold-700 text-zinc-950 shadow-lg shadow-gold-900/40 ring-1 ring-gold-200/40">
            <x-app-logo-icon class="size-5" />
        </x-slot>
    </flux:sidebar.brand>
@else
    <flux:brand :name="config('app.name')" {{ $attributes }}>
        <x-slot name="logo" class="flex aspect-square size-9 items-center justify-center rounded-lg bg-linear-to-br from-gold-300 via-gold-500 to-gold-700 text-zinc-950 shadow-lg shadow-gold-900/40 ring-1 ring-gold-200/40">
            <x-app-logo-icon class="size-5" />
        </x-slot>
    </flux:brand>
@endif
