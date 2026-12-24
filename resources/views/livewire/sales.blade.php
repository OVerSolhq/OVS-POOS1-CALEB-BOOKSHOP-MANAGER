<div class="flex flex-col gap-8">

    {{-- Page heading --}}
    <div class="flex flex-col gap-6 lg:flex-row lg:items-end lg:justify-between">
        <div>
            <p class="text-[0.7rem] font-semibold uppercase tracking-[0.35em] text-gold-400">
                {{ __('Sales') }}
            </p>

            <h1 class="mt-3 font-display text-4xl leading-tight text-zinc-50 sm:text-5xl">
                {{ __("The day's takings") }}
            </h1>

            <p class="mt-4 max-w-xl text-sm leading-relaxed text-zinc-400">
                {{ __('One engine behind the counter and the order desk. Every sale takes its copies off the shelf and writes the movement to the ledger.') }}
            </p>
        </div>

        <div class="flex flex-wrap gap-2">
            @can('create', App\Models\Sale::class)
                <flux:button variant="primary" icon="receipt-percent" wire:click="startRecording">
                    {{ __('Record a sale') }}
                </flux:button>
            @endcan
        </div>
    </div>

    {{-- Summary --}}
    <flux:card class="lift">
        <flux:card.body>
            @php
                $summary = [
                    ['label' => __('Sales today'), 'value' => number_format($this->stats['sales'])],
                    ['label' => __('Taken today'), 'value' => \App\Support\Money::of($this->stats['revenue'])->format()],
                    ['label' => __('Copies sold'), 'value' => number_format($this->stats['copies'])],
                    ['label' => __('Returned'), 'value' => number_format($this->stats['returned'])],
                ];
            @endphp

            <dl class="grid grid-cols-2 divide-y divide-zinc-900/5 sm:grid-cols-4 sm:divide-x sm:divide-y-0 dark:divide-white/5">
                @foreach ($summary as $item)
                    <div class="px-4 py-5 sm:px-6">
                        <dt class="text-[0.68rem] font-semibold uppercase tracking-[0.2em] text-zinc-500 dark:text-zinc-400">
                            {{ $item['label'] }}
                        </dt>

                        <dd class="mt-2 font-display text-3xl leading-none text-zinc-50">
                            {{ $item['value'] }}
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

    {{-- Record a sale --}}
    @if ($showRecordForm)
        <flux:card class="lift">
            <flux:card.header>
                <div class="flex items-start justify-between gap-4">
                    <div>
                        <flux:card.heading size="lg">{{ __('Record a sale') }}</flux:card.heading>
                        <flux:card.subheading>{{ __('The copies leave the shelf the moment the sale is booked.') }}</flux:card.subheading>
                    </div>

                    <flux:button variant="ghost" size="sm" icon="x-mark" square wire:click="$set('showRecordForm', false)" />
                </div>
            </flux:card.header>

            <flux:card.body>
                <form wire:submit="recordSale" class="flex flex-col gap-4">

                    <div class="grid gap-4 sm:grid-cols-3">
                        <flux:select wire:model="recordLocationId" label="Branch" required>
                            <flux:select.option value="">{{ __('Choose a branch') }}</flux:select.option>
                            @foreach ($this->locations as $location)
                                <flux:select.option value="{{ $location->id }}">{{ $location->name }}</flux:select.option>
                            @endforeach
                        </flux:select>

                        <flux:select wire:model="recordChannel" label="Where it came from" required>
                            <flux:select.option value="walk_in">{{ __('Counter sale') }}</flux:select.option>
                            <flux:select.option value="order">{{ __('Customer order') }}</flux:select.option>
                        </flux:select>

                        <flux:input wire:model="recordCustomer" label="Customer" placeholder="Who is buying" />
                    </div>

                    {{-- The basket --}}
                    <div class="flex flex-col gap-3">
                        <div class="grid grid-cols-12 items-center gap-2 text-[0.68rem] font-semibold uppercase tracking-[0.18em] text-zinc-500 dark:text-zinc-400">
                            <div class="col-span-12 sm:col-span-6">{{ __('Title') }}</div>
                            <div class="col-span-6 sm:col-span-2">{{ __('Copies') }}</div>
                            <div class="col-span-6 sm:col-span-3">{{ __('Price') }}</div>
                            <div class="col-span-12 sm:col-span-1"></div>
                        </div>

                        @foreach ($this->basket as $index => $line)
                            @php
                                $price = ($line['product_id'] ?? '') !== '' ? $this->priceFor((int) $line['product_id']) : null;
                            @endphp

                            <div wire:key="basket-{{ $index }}" class="grid grid-cols-12 items-end gap-2">
                                <div class="col-span-12 sm:col-span-6">
                                    <flux:select wire:model.live="basket.{{ $index }}.product_id" required>
                                        <flux:select.option value="">{{ __('Choose a title') }}</flux:select.option>
                                        @foreach ($this->products as $product)
                                            @php
                                                $optionPrice = $product->currentPrice();
                                            @endphp
                                            <flux:select.option value="{{ $product->id }}">
                                                {{ $product->name }}@if ($optionPrice) &middot; {{ \App\Support\Money::of($optionPrice->amount, $optionPrice->currency)->format() }} @endif
                                            </flux:select.option>
                                        @endforeach
                                    </flux:select>
                                </div>

                                <div class="col-span-6 sm:col-span-2">
                                    <flux:input wire:model.live.debounce.400ms="basket.{{ $index }}.quantity" type="number" min="1" />
                                </div>

                                <div class="col-span-6 sm:col-span-3 pb-2 text-sm text-zinc-400">
                                    {{ $price ? \App\Support\Money::of($price->amount, $price->currency)->format() : '—' }}
                                </div>

                                <div class="col-span-12 flex justify-end pb-2 sm:col-span-1">
                                    @if (count($this->basket) > 1)
                                        <flux:button size="sm" variant="ghost" icon="x-mark" square wire:click="removeLine({{ $index }})" aria-label="{{ __('Remove this title') }}" />
                                    @endif
                                </div>
                            </div>
                        @endforeach
                    </div>

                    @error('basket')
                        <p class="text-sm text-red-500">{{ $message }}</p>
                    @enderror

                    <div>
                        <flux:button size="sm" variant="ghost" icon="plus" wire:click="addLine">
                            {{ __('Add another title') }}
                        </flux:button>
                    </div>

                    <div class="grid gap-4 sm:grid-cols-3">
                        <flux:input wire:model="recordPhone" label="Phone" placeholder="0803 000 0000" />

                        <flux:input wire:model.live.debounce.400ms="recordDiscount" label="Discount" description="Leave empty for none." placeholder="0.00" />

                        <flux:input wire:model.live.debounce.400ms="recordTax" label="Tax" description="Leave empty for none." placeholder="0.00" />
                    </div>

                    <flux:input wire:model="recordNotes" label="Note" placeholder="Anything the counter should know" />

                    <div class="flex flex-col gap-3 border-t border-zinc-900/10 pt-4 sm:flex-row sm:items-center sm:justify-between dark:border-white/10">
                        <div class="text-sm text-zinc-400">
                            {{ __('Total') }}
                            <span class="font-display text-2xl text-zinc-50">
                                {{ \App\Support\Money::of($this->basketTotal)->format() }}
                            </span>
                        </div>

                        <div class="flex justify-end gap-2">
                            <flux:button type="button" variant="ghost" wire:click="$set('showRecordForm', false)">
                                {{ __('Cancel') }}
                            </flux:button>

                            <flux:button type="submit" variant="primary" icon="receipt-percent">
                                {{ __('Book the sale') }}
                            </flux:button>
                        </div>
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

        <div class="sm:w-44">
            <flux:select wire:model.live="statusFilter">
                <flux:select.option value="">{{ __('Every sale') }}</flux:select.option>
                <flux:select.option value="completed">{{ __('Completed') }}</flux:select.option>
                <flux:select.option value="refunded">{{ __('Refunded') }}</flux:select.option>
                <flux:select.option value="voided">{{ __('Voided') }}</flux:select.option>
            </flux:select>
        </div>

        <div class="sm:w-44">
            <flux:select wire:model.live="channelFilter">
                <flux:select.option value="">{{ __('Every source') }}</flux:select.option>
                <flux:select.option value="walk_in">{{ __('Counter sale') }}</flux:select.option>
                <flux:select.option value="order">{{ __('Customer order') }}</flux:select.option>
            </flux:select>
        </div>

        <div class="sm:w-44">
            <flux:select wire:model.live="locationFilter">
                <flux:select.option value="">{{ __('All branches') }}</flux:select.option>
                @foreach ($this->locations as $location)
                    <flux:select.option value="{{ $location->id }}">{{ $location->name }}</flux:select.option>
                @endforeach
            </flux:select>
        </div>
    </div>

    {{-- Sales --}}
    <flux:card body="flush">
        <flux:card.body>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">

                    <thead class="border-b border-zinc-900/10 bg-zinc-50/80 dark:border-white/10 dark:bg-white/5">
                        <tr>
                            <th class="px-5 py-3 text-[0.68rem] font-semibold uppercase tracking-[0.18em] text-zinc-500 dark:text-zinc-400">{{ __('Reference') }}</th>
                            <th class="px-5 py-3 text-[0.68rem] font-semibold uppercase tracking-[0.18em] text-zinc-500 dark:text-zinc-400">{{ __('Customer') }}</th>
                            <th class="px-5 py-3 text-[0.68rem] font-semibold uppercase tracking-[0.18em] text-zinc-500 dark:text-zinc-400">{{ __('Source') }}</th>
                            <th class="px-5 py-3 text-right text-[0.68rem] font-semibold uppercase tracking-[0.18em] text-zinc-500 dark:text-zinc-400">{{ __('Copies') }}</th>
                            <th class="px-5 py-3 text-right text-[0.68rem] font-semibold uppercase tracking-[0.18em] text-zinc-500 dark:text-zinc-400">{{ __('Total') }}</th>
                            <th class="px-5 py-3 text-[0.68rem] font-semibold uppercase tracking-[0.18em] text-zinc-500 dark:text-zinc-400">{{ __('State') }}</th>
                            <th class="px-5 py-3 text-right text-[0.68rem] font-semibold uppercase tracking-[0.18em] text-zinc-500 dark:text-zinc-400">{{ __('Actions') }}</th>
                        </tr>
                    </thead>

                    <tbody class="divide-y divide-zinc-900/5 dark:divide-white/5">
                        @forelse ($this->sales as $sale)
                            <tr wire:key="sale-{{ $sale->id }}" class="transition-colors hover:bg-gold-500/5">

                                <td class="px-5 py-4">
                                    <div class="font-mono text-xs text-zinc-400">{{ $sale->reference }}</div>
                                    <div class="mt-1 truncate text-xs text-zinc-500">
                                        {{ $sale->items->pluck('product_name')->join(', ') }}
                                    </div>
                                </td>

                                <td class="px-5 py-4">
                                    @if ($sale->customer_name)
                                        <div class="text-zinc-100">{{ $sale->customer_name }}</div>
                                        @if ($sale->customer_phone)
                                            <div class="text-xs text-zinc-500">{{ $sale->customer_phone }}</div>
                                        @endif
                                    @else
                                        <span class="text-xs text-zinc-500">{{ __('Counter sale') }}</span>
                                    @endif
                                </td>

                                <td class="px-5 py-4">
                                    <flux:badge color="{{ $sale->channel === 'order' ? 'amber' : 'zinc' }}" variant="soft" size="sm">
                                        {{ $sale->channel === 'order' ? __('Order') : __('Counter') }}
                                    </flux:badge>
                                    <div class="mt-1 text-xs text-zinc-500">{{ $sale->location->name }}</div>
                                </td>

                                <td class="px-5 py-4 text-right">
                                    <span class="font-display text-xl text-zinc-50">{{ number_format($sale->items->sum('quantity')) }}</span>
                                </td>

                                <td class="px-5 py-4 text-right">
                                    <span class="font-display text-xl text-gold-400">
                                        {{ \App\Support\Money::of($sale->total, $sale->currency)->format() }}
                                    </span>
                                </td>

                                <td class="px-5 py-4">
                                    @php
                                        $tone = match ($sale->status) {
                                            'completed' => 'emerald',
                                            'refunded' => 'amber',
                                            'voided' => 'red',
                                            default => 'zinc',
                                        };

                                        $label = match ($sale->status) {
                                            'completed' => __('Completed'),
                                            'refunded' => __('Refunded'),
                                            'voided' => __('Voided'),
                                            default => __('Pending'),
                                        };
                                    @endphp

                                    <flux:badge :color="$tone" variant="soft" size="sm">{{ $label }}</flux:badge>
                                </td>

                                <td class="px-5 py-4">
                                    <div class="flex items-center justify-end gap-1">
                                        @can('refund', $sale)
                                            @if ($sale->status === 'completed')
                                                <flux:button
                                                    size="sm"
                                                    variant="ghost"
                                                    icon="receipt-refund"
                                                    wire:click="refund({{ $sale->id }})"
                                                    wire:confirm="{{ __('Refund this sale and put the copies back on the shelf?') }}"
                                                    aria-label="{{ __('Refund') }}"
                                                />
                                            @endif
                                        @endcan

                                        @can('voidSale', $sale)
                                            @if ($sale->status === 'completed')
                                                <flux:button
                                                    size="sm"
                                                    variant="ghost"
                                                    icon="x-circle"
                                                    wire:click="voidSale({{ $sale->id }})"
                                                    wire:confirm="{{ __('Void this sale and put the copies back on the shelf?') }}"
                                                    aria-label="{{ __('Void') }}"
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
                                            <flux:icon name="receipt-percent" variant="outline" />
                                        </span>

                                        <div class="font-medium text-zinc-300">
                                            {{ __('No sales on the books yet.') }}
                                        </div>

                                        <div class="text-sm text-zinc-500">
                                            {{ __('Record a sale to see it here.') }}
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
            {{ $this->sales->links() }}
        </flux:card.footer>
    </flux:card>
</div>