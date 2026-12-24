<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-screen bg-white antialiased dark:bg-ink dark:bg-lantern">
        <div class="relative flex min-h-svh flex-col items-center justify-center gap-6 p-6 md:p-10">
            <div aria-hidden="true" class="pointer-events-none absolute inset-x-0 top-0 h-px bg-linear-to-r from-transparent via-gold-500/60 to-transparent"></div>

            <div class="flex w-full max-w-md flex-col gap-6">
                <a href="{{ route('home') }}" class="flex flex-col items-center gap-3 font-medium" wire:navigate>
                    <span class="flex size-12 items-center justify-center rounded-xl bg-linear-to-br from-gold-300 via-gold-500 to-gold-700 text-zinc-950 shadow-lg shadow-gold-900/40 ring-1 ring-gold-200/40">
                        <x-app-logo-icon class="size-7" />
                    </span>

                    <span class="font-display text-lg tracking-tight text-zinc-100">
                        {{ config('app.name') }}
                    </span>
                </a>

                <div class="flex flex-col gap-6">
                    <div class="rounded-2xl border border-gold-900/40 bg-white/5 px-8 py-8 text-zinc-200 shadow-2xl shadow-black/40 backdrop-blur-sm">
                        {{ $slot }}
                    </div>
                </div>
            </div>
        </div>

        @persist('toast')
            <flux:toast.group>
                <flux:toast />
            </flux:toast.group>
        @endpersist

        @fluxScripts
    </body>
</html>
