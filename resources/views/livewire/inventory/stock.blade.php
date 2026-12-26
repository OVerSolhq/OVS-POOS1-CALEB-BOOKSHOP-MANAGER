<div class="flex flex-col gap-8">

    {{-- Page heading --}}
    <div class="flex flex-col gap-6 lg:flex-row lg:items-end lg:justify-between">
        <div>
            <p class="text-[0.7rem] font-semibold uppercase tracking-[0.35em] text-gold-400">
                {{ __('Inventory') }}
            </p>

            <h1 class="mt-3 font-display text-4xl leading-tight text-zinc-50 sm:text-5xl">
                {{ __('Stock') }}
            </h1>

            <p class="mt-4 max-w-xl text-sm leading-relaxed text-zinc-400">
                {{ __('What is on the shelf, what is spoken for, and what can still be sold, counted by branch. Every change is written to the ledger, so the count can always be traced.') }}
            </p>
        </div>

        <div class="flex flex-wrap gap-2">
            <flux:button variant="outline" color="amber" icon="book-open" :href="route('inventory.movements.index')" wire:navigate>
                {{ __('Ledger') }}
            </flux:button>

            @can('adjust', App\Models\StockMovement::class)
                <flux:button variant="outline" icon="scale" wire:click="startAdjust(0)">
                    {{ __('Adjust count') }}
                </flux:button>
            @endcan

            @can('receive', App\Models\StockMovement::class)
                <flux:button variant="primary" icon="arrow-down-tray" wire:click="startReceive(0)">
                    {{ __('Receive stock') }}
                </flux:button>
            @endcan
        </div>
    </div>

    {{-- Summary --}}
    <flux:card class="lift">
        <flux:card.body>
            @php
                $summary = [
                    ['label' => __('Copies on hand'), 'value' => $this->stats['on_hand']],
                    ['label' => __('Set aside'), 'value' => $this->stats['reserved']],
                    ['label' => __('Available to sell'), 'value' => $this->stats['available']],
                    ['label' => __('Titles stocked'), 'value' => $this->stats['titles']],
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

    {{-- Receive stock --}}
    @if ($showReceiveForm)
        <flux:card class="lift">
            <flux:card.header>
                <div class="flex items-start justify-between gap-4">
                    <div>
                        <flux:card.heading size="lg">{{ __('Receive stock') }}</flux:card.heading>
                        <flux:card.subheading>{{ __('Copies that have arrived and are being put on the shelf.') }}</flux:card.subheading>
                    </div>

                    <flux:button variant="ghost" size="sm" icon="x-mark" square wire:click="$set('showReceiveForm', false)" />
                </div>
            </flux:card.header>

            <flux:card.body>
                <form wire:submit="receiveStock" class="flex flex-col gap-4">

                    <div class="grid gap-4 sm:grid-cols-3">
                        <flux:select wire:model="receiveProductId" label="Title" required>
                            <flux:select.option value="">{{ __('Choose a title') }}</flux:select.option>
                            @foreach ($this->products as $product)
                                <flux:select.option value="{{ $product->id }}">{{ $product->name }}</flux:select.option>
                            @endforeach
                        </flux:select>

                        <flux:select wire:model="receiveLocationId" label="Branch" required>
                            <flux:select.option value="">{{ __('Choose a branch') }}</flux:select.option>
                            @foreach ($this->locations as $location)
                                <flux:select.option value="{{ $location->id }}">{{ $location->name }}</flux:select.option>
                            @endforeach
                        </flux:select>

                        <flux:input wire:model="receiveQuantity" type="number" min="1" label="Copies received" placeholder="12" required />
                    </div>

                    <flux:input wire:model="receiveNote" label="Note" placeholder="Delivery from the publisher" />

                    <div class="flex justify-end gap-2 pt-3">
                        <flux:button type="button" variant="ghost" wire:click="$set('showReceiveForm', false)">
                            {{ __('Cancel') }}
                        </flux:button>

                        <flux:button type="submit" variant="primary">
                            {{ __('Receive') }}
                        </flux:button>
                    </div>
                </form>
            </flux:card.body>
        </flux:card>
    @endif

    {{-- Adjust stock --}}
    @if ($showAdjustForm)
        <flux:card class="lift">
            <flux:card.header>
                <div class="flex items-start justify-between gap-4">
                    <div>
                        <flux:card.heading size="lg">{{ __('Adjust the count') }}</flux:card.heading>
                        <flux:card.subheading>{{ __('Correct the count when the shelf and the ledger disagree. Use a negative number for shrinkage.') }}</flux:card.subheading>
                    </div>

                    <flux:button variant="ghost" size="sm" icon="x-mark" square wire:click="$set('showAdjustForm', false)" />
                </div>
            </flux:card.header>

            <flux:card.body>
                <form wire:submit="adjustStock" class="flex flex-col gap-4">

                    <div class="grid gap-4 sm:grid-cols-3">
                        <flux:select wire:model="adjustProductId" label="Title" required>
                            <flux:select.option value="">{{ __('Choose a title') }}</flux:select.option>
                            @foreach ($this->products as $product)
                                <flux:select.option value="{{ $product->id }}">{{ $product->name }}</flux:select.option>
                            @endforeach
                        </flux:select>

                        <flux:select wire:model="adjustLocationId" label="Branch" required>
                            <flux:select.option value="">{{ __('Choose a branch') }}</flux:select.option>
                            @foreach ($this->locations as $location)
                                <flux:select.option value="{{ $location->id }}">{{ $location->name }}</flux:select.option>
                            @endforeach
                        </flux:select>

                        <flux:input wire:model="adjustQuantity" label="Change" description="For example 2 to add, or -3 for shrinkage." placeholder="-3" required />
                    </div>

                    <flux:input wire:model="adjustReason" label="Reason" placeholder="Two copies water damaged" />

                    <div class="flex justify-end gap-2 pt-3">
                        <flux:button type="button" variant="ghost" wire:click="$set('showAdjustForm', false)">
                            {{ __('Cancel') }}
                        </flux:button>

                        <flux:button type="submit" variant="primary">
                            {{ __('Adjust') }}
                        </flux:button>
                    </div>
                </form>
            </flux:card.body>
        </flux:card>
    @endif

    {{-- Filters --}}
    <div class="flex flex-col gap-3 sm:flex-row">
        <div class="flex-1">
            <flux:input wire:model.live.debounce.300ms="search" placeholder="Search by title or stock code..." icon="magnifying-glass" />
        </div>

        <div class="sm:w-56">
            <flux:select wire:model.live="locationFilter">
                <flux:select.option value="">{{ __('All branches') }}</flux:select.option>
                @foreach ($this->locations as $location)
                    <flux:select.option value="{{ $location->id }}">{{ $location->name }}</flux:select.option>
                @endforeach
            </flux:select>
        </div>
    </div>

    {{-- Stock records --}}
    <flux:card body="flush">
        <flux:card.body>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">

                    <thead class="border-b border-zinc-900/10 bg-zinc-50/80 dark:border-white/10 dark:bg-white/5">
                        <tr>
                            <th class="px-5 py-3 text-[0.68rem] font-semibold uppercase tracking-[0.18em] text-zinc-500 dark:text-zinc-400">{{ __('Title') }}</th>
                            <th class="px-5 py-3 text-[0.68rem] font-semibold uppercase tracking-[0.18em] text-zinc-500 dark:text-zinc-400">{{ __('Branch') }}</th>
                            <th class="px-5 py-3 text-right text-[0.68rem] font-semibold uppercase tracking-[0.18em] text-zinc-500 dark:text-zinc-400">{{ __('On hand') }}</th>
                            <th class="px-5 py-3 text-right text-[0.68rem] font-semibold uppercase tracking-[0.18em] text-zinc-500 dark:text-zinc-400">{{ __('Set aside') }}</th>
                            <th class="px-5 py-3 text-right text-[0.68rem] font-semibold uppercase tracking-[0.18em] text-zinc-500 dark:text-zinc-400">{{ __('Available') }}</th>
                            <th class="px-5 py-3 text-right text-[0.68rem] font-semibold uppercase tracking-[0.18em] text-zinc-500 dark:text-zinc-400">{{ __('Actions') }}</th>
                        </tr>
                    </thead>

                    <tbody class="divide-y divide-zinc-900/5 dark:divide-white/5">
                        @forelse ($this->stockLevels as $level)
                            <tr wire:key="level-{{ $level->id }}" class="transition-colors hover:bg-gold-500/5">

                                <td class="px-5 py-4">
                                    <div class="min-w-0">
                                        <div class="truncate font-medium text-zinc-100">{{ $level->product->name }}</div>
                                        <div class="truncate text-xs text-zinc-500">{{ $level->product->sku }}</div>
                                    </div>
                                </td>

                                <td class="px-5 py-4">
                                    <flux:badge color="zinc" variant="soft" size="sm">{{ $level->location->name }}</flux:badge>
                                </td>

                                <td class="px-5 py-4 text-right">
                                    <span class="font-display text-xl text-zinc-50">{{ number_format($level->on_hand) }}</span>
                                </td>

                                <td class="px-5 py-4 text-right text-zinc-400">
                                    {{ number_format($level->reserved) }}
                                </td>

                                <td class="px-5 py-4 text-right">
                                    <span class="font-display text-xl {{ $level->available() > 0 ? 'text-zinc-50' : 'text-red-400' }}">{{ number_format($level->available()) }}</span>

                                    @if ($level->available() === 0)
                                        <flux:badge color="red" variant="soft" size="sm" class="ms-2">{{ __('Out of stock') }}</flux:badge>
                                    @endif
                                </td>

                                <td class="px-5 py-4">
                                    <div class="flex items-center justify-end gap-1">
                                        @can('receive', App\Models\StockMovement::class)
                                            <flux:button size="sm" variant="ghost" icon="arrow-down-tray" wire:click="startReceive({{ $level->product_id }}, {{ $level->location_id }})" aria-label="{{ __('Receive') }}" />
                                        @endcan

                                        @can('adjust', App\Models\StockMovement::class)
                                            <flux:button size="sm" variant="ghost" icon="scale" wire:click="startAdjust({{ $level->product_id }}, {{ $level->location_id }})" aria-label="{{ __('Adjust') }}" />
                                        @endcan
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="px-5 py-14 text-center">
                                    <div class="flex flex-col items-center gap-2">
                                        <span class="flex size-10 items-center justify-center rounded-full border border-gold-500/30 bg-gold-500/10 text-gold-400">
                                            <flux:icon name="archive-box" variant="outline" />
                                        </span>

                                        <div class="font-medium text-zinc-300">
                                            {{ __('Nothing on the shelf yet.') }}
                                        </div>

                                        <div class="text-sm text-zinc-500">
                                            {{ __('Receive stock to open the first stock record.') }}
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
            {{ $this->stockLevels->links() }}
        </flux:card.footer>
    </flux:card>
</div>