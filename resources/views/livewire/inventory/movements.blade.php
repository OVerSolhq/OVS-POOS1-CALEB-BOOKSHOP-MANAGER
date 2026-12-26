<div class="flex flex-col gap-8">

    {{-- Page heading --}}
    <div class="flex flex-col gap-6 lg:flex-row lg:items-end lg:justify-between">
        <div>
            <p class="text-[0.7rem] font-semibold uppercase tracking-[0.35em] text-gold-400">
                {{ __('Inventory') }}
            </p>

            <h1 class="mt-3 font-display text-4xl leading-tight text-zinc-50 sm:text-5xl">
                {{ __('Stock ledger') }}
            </h1>

            <p class="mt-4 max-w-xl text-sm leading-relaxed text-zinc-400">
                {{ __('Every movement of stock, in the order it happened. Nothing in this ledger is ever edited or removed.') }}
            </p>
        </div>

        <div class="flex flex-wrap gap-2">
            <flux:button variant="outline" color="amber" icon="archive-box" :href="route('inventory.stock.index')" wire:navigate>
                {{ __('Stock on hand') }}
            </flux:button>

            @can('receive', App\Models\StockMovement::class)
                <flux:button variant="primary" icon="arrow-down-tray" :href="route('inventory.stock.index')" wire:navigate>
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
                    ['label' => __('Movements'), 'value' => $this->stats['movements']],
                    ['label' => __('Copies added'), 'value' => $this->stats['received']],
                    ['label' => __('Copies removed'), 'value' => $this->stats['removed']],
                    ['label' => __('Copies set aside'), 'value' => $this->stats['set_aside']],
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

    {{-- Filters --}}
    <div class="flex flex-col gap-3 sm:flex-row">
        <div class="flex-1">
            <flux:input wire:model.live.debounce.300ms="search" placeholder="Search by title or stock code..." icon="magnifying-glass" />
        </div>

        <div class="sm:w-48">
            <flux:select wire:model.live="typeFilter">
                <flux:select.option value="">{{ __('Every movement') }}</flux:select.option>
                <flux:select.option value="receipt">{{ __('Receipts') }}</flux:select.option>
                <flux:select.option value="adjustment">{{ __('Adjustments') }}</flux:select.option>
                <flux:select.option value="sale">{{ __('Sales') }}</flux:select.option>
                <flux:select.option value="sale_return">{{ __('Returned sales') }}</flux:select.option>
                <flux:select.option value="reservation_hold">{{ __('Holds') }}</flux:select.option>
                <flux:select.option value="reservation_release">{{ __('Released holds') }}</flux:select.option>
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

    {{-- Ledger --}}
    <flux:card body="flush">
        <flux:card.body>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">

                    <thead class="border-b border-zinc-900/10 bg-zinc-50/80 dark:border-white/10 dark:bg-white/5">
                        <tr>
                            <th class="px-5 py-3 text-[0.68rem] font-semibold uppercase tracking-[0.18em] text-zinc-500 dark:text-zinc-400">{{ __('Title') }}</th>
                            <th class="px-5 py-3 text-[0.68rem] font-semibold uppercase tracking-[0.18em] text-zinc-500 dark:text-zinc-400">{{ __('Movement') }}</th>
                            <th class="px-5 py-3 text-right text-[0.68rem] font-semibold uppercase tracking-[0.18em] text-zinc-500 dark:text-zinc-400">{{ __('On hand') }}</th>
                            <th class="px-5 py-3 text-right text-[0.68rem] font-semibold uppercase tracking-[0.18em] text-zinc-500 dark:text-zinc-400">{{ __('Set aside') }}</th>
                            <th class="px-5 py-3 text-right text-[0.68rem] font-semibold uppercase tracking-[0.18em] text-zinc-500 dark:text-zinc-400">{{ __('Available') }}</th>
                            <th class="px-5 py-3 text-[0.68rem] font-semibold uppercase tracking-[0.18em] text-zinc-500 dark:text-zinc-400">{{ __('When') }}</th>
                        </tr>
                    </thead>

                    <tbody class="divide-y divide-zinc-900/5 dark:divide-white/5">
                        @forelse ($this->movements as $movement)
                            @php
                                $tone = match ($movement->type) {
                                    'receipt' => 'emerald',
                                    'sale' => 'sky',
                                    'sale_return' => 'rose',
                                    'reservation_hold' => 'violet',
                                    'reservation_release' => 'teal',
                                    default => 'amber',
                                };
                            @endphp

                            <tr wire:key="movement-{{ $movement->id }}" class="transition-colors hover:bg-gold-500/5">

                                <td class="px-5 py-4">
                                    <div class="min-w-0">
                                        <div class="truncate font-medium text-zinc-100">{{ $movement->product->name }}</div>
                                        <div class="flex items-center gap-2 text-xs text-zinc-500">
                                            <span class="truncate">{{ $movement->product->sku }}</span>
                                            <flux:badge color="zinc" variant="soft" size="sm">{{ $movement->location->name }}</flux:badge>
                                        </div>
                                    </div>
                                </td>

                                <td class="px-5 py-4">
                                    <flux:badge :color="$tone" variant="soft" size="sm">{{ $movement->typeLabel() }}</flux:badge>

                                    @if ($movement->on_hand_delta !== 0)
                                        <div class="mt-1 text-xs {{ $movement->on_hand_delta > 0 ? 'text-emerald-400' : 'text-red-400' }}">
                                            {{ $movement->on_hand_delta > 0 ? '+'.$movement->on_hand_delta : $movement->on_hand_delta }} on hand
                                        </div>
                                    @endif

                                    @if ($movement->reserved_delta !== 0)
                                        <div class="mt-1 text-xs {{ $movement->reserved_delta > 0 ? 'text-violet-400' : 'text-teal-400' }}">
                                            {{ $movement->reserved_delta > 0 ? '+'.$movement->reserved_delta : $movement->reserved_delta }} set aside
                                        </div>
                                    @endif

                                    @if ($movement->note)
                                        <div class="mt-1 max-w-xs truncate text-xs text-zinc-500">{{ $movement->note }}</div>
                                    @endif
                                </td>

                                <td class="px-5 py-4 text-right text-zinc-300">
                                    {{ number_format($movement->on_hand_after) }}
                                </td>

                                <td class="px-5 py-4 text-right text-zinc-300">
                                    {{ number_format($movement->reserved_after) }}
                                </td>

                                <td class="px-5 py-4 text-right font-display text-lg text-zinc-50">
                                    {{ number_format($movement->availableAfter()) }}
                                </td>

                                <td class="px-5 py-4 whitespace-nowrap text-zinc-500">
                                    {{ $movement->created_at?->format('d M Y H:i') }}

                                    @if ($movement->user)
                                        <div class="text-xs text-zinc-600">{{ $movement->user->name }}</div>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="px-5 py-14 text-center">
                                    <div class="flex flex-col items-center gap-2">
                                        <span class="flex size-10 items-center justify-center rounded-full border border-gold-500/30 bg-gold-500/10 text-gold-400">
                                            <flux:icon name="document-text" variant="outline" />
                                        </span>

                                        <div class="font-medium text-zinc-300">
                                            {{ __('The ledger is empty.') }}
                                        </div>

                                        <div class="text-sm text-zinc-500">
                                            {{ __('Receive stock to write the first entry.') }}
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
            {{ $this->movements->links() }}
        </flux:card.footer>
    </flux:card>
</div>