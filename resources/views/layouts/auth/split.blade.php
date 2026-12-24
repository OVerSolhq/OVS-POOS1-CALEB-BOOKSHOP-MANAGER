<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-screen bg-white antialiased dark:bg-ink dark:bg-lantern">
        <div class="relative grid h-dvh flex-col items-center justify-center px-8 sm:px-0 lg:max-w-none lg:grid-cols-2 lg:px-0">
            <div class="relative hidden h-full flex-col overflow-hidden p-10 text-white lg:flex">
                <div aria-hidden="true" class="absolute inset-0 bg-ink"></div>
                <div aria-hidden="true" class="absolute inset-0 bg-lantern"></div>
                <div aria-hidden="true" class="absolute -right-32 top-1/4 size-96 rounded-full border border-gold-500/15"></div>
                <div aria-hidden="true" class="absolute -right-20 top-[30%] size-72 rounded-full border border-gold-500/20"></div>

                <a href="{{ route('home') }}" class="relative z-20 flex items-center gap-3 text-lg font-medium" wire:navigate>
                    <span class="flex size-11 items-center justify-center rounded-xl bg-linear-to-br from-gold-300 via-gold-500 to-gold-700 text-zinc-950 shadow-lg shadow-gold-900/40 ring-1 ring-gold-200/40">
                        <x-app-logo-icon class="size-6" />
                    </span>

                    <span class="font-display text-xl tracking-tight text-zinc-100">
                        {{ config('app.name') }}
                    </span>
                </a>

                @php
                    [$message, $author] = str(Illuminate\Foundation\Inspiring::quotes()->random())->explode('-');
                @endphp

                <div class="relative z-20 mt-auto">
                    <blockquote class="space-y-3">
                        <flux:heading size="lg" class="font-display text-2xl leading-snug text-zinc-100">&ldquo;{{ trim($message) }}&rdquo;</flux:heading>
                        <footer><flux:heading class="text-sm font-normal text-gold-400">&mdash; {{ trim($author) }}</flux:heading></footer>
                    </blockquote>
                </div>
            </div>

            <div class="relative w-full lg:p-8">
                <div class="mx-auto flex w-full flex-col justify-center space-y-6 sm:w-[350px]">
                    <a href="{{ route('home') }}" class="z-20 flex flex-col items-center gap-3 font-medium lg:hidden" wire:navigate>
                        <span class="flex size-12 items-center justify-center rounded-xl bg-linear-to-br from-gold-300 via-gold-500 to-gold-700 text-zinc-950 shadow-lg shadow-gold-900/40 ring-1 ring-gold-200/40">
                            <x-app-logo-icon class="size-7" />
                        </span>

                        <span class="font-display text-lg tracking-tight text-zinc-100">
                            {{ config('app.name') }}
                        </span>
                    </a>

                    {{ $slot }}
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
