<div class="flex flex-col gap-8">

    {{-- Page heading --}}
    <div class="flex flex-col gap-6 lg:flex-row lg:items-end lg:justify-between">
        <div>
            <p class="text-[0.7rem] font-semibold uppercase tracking-[0.35em] text-gold-400">
                {{ __('Reservations') }}
            </p>

            <h1 class="mt-3 font-display text-4xl leading-tight text-zinc-50 sm:text-5xl">
                {{ __('Holds on the shelf') }}
            </h1>

            <p class="mt-4 max-w-xl text-sm leading-relaxed text-zinc-400">
                {{ __('A reserved copy is set aside the moment the hold is made, so it cannot be sold twice. It stays on the shelf but it stops being sellable, and letting the hold go makes it available again.') }}
            </p>
        </div>

        <div class="flex flex-wrap gap-2">
            @can('create', App\Models\Reservation::class)
                <flux:button variant="primary" icon="hand-raised" wire:click="$set('showReserveForm', true)">
                    {{ __('Hold copies') }}
                </flux:button>
            @endcan
        </div>
    </div>

    {{-- Summary --}}
    <flux:card class="lift">
        <flux:card.body>
            @php
                $summary = [
                    ['label' => __('Open holds'), 'value' => $this->stats['active']],
                    ['label' => __('Copies held'), 'value' => $this->stats['copies']],
                    ['label' => __('Closed'), 'value' => $this->stats['closed']],
                    ['label' => __('Ending within a day'), 'value' => $this->stats['expiring']],
                ];
            @endphp

            <dl class="grid grid-cols-2 divide-y divide-zinc-900/5 sm:grid-cols-4 sm:divide-x sm:divide-y-0 dark:divide-white/5">
                @foreach ($summary as $item)
                    <div class="px-4 py-5 sm:px-6">
                        <dt class="text-[0.68rem] font-semibold uppercase tracking-[0.2em] text-zinc-500 dark:text-zinc-400">
                            {{ $item['label'] }}
                        </dt>

                        <dd class="mt-2 font-display text-3xl leading-none text-zinc-50">
                            {{ number_format($item['value']) }}
                        </dd>
                    </div>
                @endforeach
            </dl>
        </flux:card.body>
    </flux:card>

    {{-- Flash messages --}}
    @if (session('status'))
        <flux:callout variant="success" icon="check-circle">
            {{ session('status') }}
        </flux:callout>
    @endif

    @if (session('error'))
        <flux:callout variant="danger" icon="exclamation-triangle">
            {{ session('error') }}
        </flux:callout>
    @endif

    {{-- Hold copies --}}
    @if ($showReserveForm)
        <flux:card class="lift">
            <flux:card.header>
                <div class="flex items-start justify-between gap-4">
                    <div>
                        <flux:card.heading size="lg">{{ __('Hold copies for a customer') }}</flux:card.heading>
                        <flux:card.subheading>{{ __('The copies leave the shelf now and come back when the hold is released or runs out.') }}</flux:card.subheading>
                    </div>

                    <flux:button variant="ghost" size="sm" icon="x-mark" square wire:click="$set('showReserveForm', false)" />
                </div>
            </flux:card.header>

            <flux:card.body>
                <form wire:submit="reserve" class="flex flex-col gap-4">

                    <div class="grid gap-4 sm:grid-cols-3">
                        <flux:select wire:model="reserveProductId" label="Title" required>
                            <flux:select.option value="">{{ __('Choose a title') }}</flux:select.option>
                            @foreach ($this->products as $product)
                                <flux:select.option value="{{ $product->id }}">{{ $product->name }}</flux:select.option>
                            @endforeach
                        </flux:select>

                        <flux:select wire:model="reserveLocationId" label="Branch" required>
                            <flux:select.option value="">{{ __('Choose a branch') }}</flux:select.option>
                            @foreach ($this->locations as $location)
                                <flux:select.option value="{{ $location->id }}">{{ $location->name }}</flux:select.option>
                            @endforeach
                        </flux:select>

                        <flux:input wire:model="reserveQuantity" type="number" min="1" label="Copies to hold" placeholder="1" required />
                    </div>

                    <div class="grid gap-4 sm:grid-cols-3">
                        <flux:input wire:model="reserveCustomer" label="Customer" placeholder="Who is collecting it" />

                        <flux:input wire:model="reservePhone" label="Phone" placeholder="0803 000 0000" />

                        <flux:input wire:model="reserveHours" type="number" min="1" label="Hold for (hours)" description="The hold ends on its own after this." required />
                    </div>

                    <flux:input wire:model="reserveNotes" label="Note" placeholder="Anything the counter should know" />

                    <div class="flex justify-end gap-2 pt-3">
                        <flux:button type="button" variant="ghost" wire:click="$set('showReserveForm', false)">
                            {{ __('Cancel') }}
                        </flux:button>

                        <flux:button type="submit" variant="primary">
                            {{ __('Hold copies') }}
                        </flux:button>
                    </div>
                </form>
            </flux:card.body>
        </flux:card>
    @endif

    {{-- Filters --}}
    <div class="flex flex-col gap-3 sm:flex-row">
        <div class="flex-1">
            <flux:input wire:model.live.debounce.300ms="search" placeholder="Search by reference, customer or title..." icon="magnifying-glass" />
        </div>

        <div class="sm:w-48">
            <flux:select wire:model.live="statusFilter">
                <flux:select.option value="active">{{ __('Open holds') }}</flux:select.option>
                <flux:select.option value="released">{{ __('Released') }}</flux:select.option>
                <flux:select.option value="expired">{{ __('Expired') }}</flux:select.option>
                <flux:select.option value="fulfilled">{{ __('Sold') }}</flux:select.option>
                <flux:select.option value="refunded">{{ __('Refunded') }}</flux:select.option>
                <flux:select.option value="all">{{ __('Every hold') }}</flux:select.option>
            </flux:select>
        </div>

        <div class="sm:w-48">
            <flux:select wire:model.live="locationFilter">
                <flux:select.option value="">{{ __('All branches') }}</flux:select.option>
                @foreach ($this->locations as $location)
                    <flux:select.option value="{{ $location->id }}">{{ $location->name }}</flux:select.option>
                @endforeach
            </flux:select>
        </div>
    </div>

    {{-- Holds --}}
    <flux:card body="flush">
        <flux:card.body>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">

                    <thead class="border-b border-zinc-900/10 bg-zinc-50/80 dark:border-white/10 dark:bg-white/5">
                        <tr>
                            <th class="px-5 py-3 text-[0.68rem] font-semibold uppercase tracking-[0.18em] text-zinc-500 dark:text-zinc-400">{{ __('Title') }}</th>
                            <th class="px-5 py-3 text-[0.68rem] font-semibold uppercase tracking-[0.18em] text-zinc-500 dark:text-zinc-400">{{ __('Reference') }}</th>
                            <th class="px-5 py-3 text-[0.68rem] font-semibold uppercase tracking-[0.18em] text-zinc-500 dark:text-zinc-400">{{ __('Customer') }}</th>
                            <th class="px-5 py-3 text-right text-[0.68rem] font-semibold uppercase tracking-[0.18em] text-zinc-500 dark:text-zinc-400">{{ __('Copies') }}</th>
                            <th class="px-5 py-3 text-[0.68rem] font-semibold uppercase tracking-[0.18em] text-zinc-500 dark:text-zinc-400">{{ __('Held until') }}</th>
                            <th class="px-5 py-3 text-[0.68rem] font-semibold uppercase tracking-[0.18em] text-zinc-500 dark:text-zinc-400">{{ __('State') }}</th>
                            <th class="px-5 py-3 text-right text-[0.68rem] font-semibold uppercase tracking-[0.18em] text-zinc-500 dark:text-zinc-400">{{ __('Actions') }}</th>
                        </tr>
                    </thead>

                    <tbody class="divide-y divide-zinc-900/5 dark:divide-white/5">
                        @forelse ($this->reservations as $reservation)
                            <tr wire:key="reservation-{{ $reservation->id }}" class="transition-colors hover:bg-gold-500/5">

                                <td class="px-5 py-4">
                                    <div class="min-w-0">
                                        <div class="truncate font-medium text-zinc-100">{{ $reservation->product->name }}</div>
                                        <div class="truncate text-xs text-zinc-500">
                                            {{ $reservation->product->sku }} &middot; {{ $reservation->location->name }}
                                        </div>
                                    </div>
                                </td>

                                <td class="px-5 py-4 whitespace-nowrap font-mono text-xs text-zinc-400">
                                    {{ $reservation->reference }}
                                </td>

                                <td class="px-5 py-4">
                                    @if ($reservation->customer_name)
                                        <div class="text-zinc-100">{{ $reservation->customer_name }}</div>
                                        @if ($reservation->customer_phone)
                                            <div class="text-xs text-zinc-500">{{ $reservation->customer_phone }}</div>
                                        @endif
                                    @else
                                        <span class="text-xs text-zinc-500">{{ __('Counter hold') }}</span>
                                    @endif
                                </td>

                                <td class="px-5 py-4 text-right">
                                    <span class="font-display text-xl text-zinc-50">{{ $reservation->quantity }}</span>
                                </td>

                                <td class="px-5 py-4 whitespace-nowrap text-zinc-500">
                                    {{ $reservation->expires_at?->format('d M Y H:i') ?? __('No end date') }}
                                </td>

                                <td class="px-5 py-4">
                                    @php
                                        $tone = match ($reservation->status) {
                                            'active' => 'amber',
                                            'fulfilled' => 'emerald',
                                            'refunded' => 'sky',
                                            'expired' => 'red',
                                            default => 'zinc',
                                        };

                                        $label = match ($reservation->status) {
                                            'active' => __('Held'),
                                            'fulfilled' => __('Sold'),
                                            'refunded' => __('Refunded'),
                                            'expired' => __('Expired'),
                                            default => __('Released'),
                                        };
                                    @endphp

                                    <flux:badge :color="$tone" variant="soft" size="sm">{{ $label }}</flux:badge>
                                </td>

                                <td class="px-5 py-4">
                                    <div class="flex items-center justify-end gap-1">
                                        @can('release', $reservation)
                                            @if ($reservation->status === 'active')
                                                <flux:button
                                                    size="sm"
                                                    variant="ghost"
                                                    icon="arrow-uturn-left"
                                                    wire:click="release({{ $reservation->id }})"
                                                    wire:confirm="{{ __('Release this hold and put the copies back?') }}"
                                                    aria-label="{{ __('Release') }}"
                                                />
                                            @endif
                                        @endcan
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="px-5 py-14 text-center">
                                    <div class="flex flex-col items-center gap-2">
                                        <span class="flex size-10 items-center justify-center rounded-full border border-gold-500/30 bg-gold-500/10 text-gold-400">
                                            <flux:icon name="hand-raised" variant="outline" />
                                        </span>

                                        <div class="font-medium text-zinc-300">
                                            {{ __('No holds on the books.') }}
                                        </div>

                                        <div class="text-sm text-zinc-500">
                                            {{ __('Hold copies to set them aside for a customer.') }}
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
            {{ $this->reservations->links() }}
        </flux:card.footer>
    </flux:card>
</div>