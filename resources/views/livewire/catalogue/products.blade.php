<div class="flex flex-col gap-8">

    {{-- Page heading --}}
    <div class="flex flex-col gap-6 lg:flex-row lg:items-end lg:justify-between">
        <div>
            <p class="text-[0.7rem] font-semibold uppercase tracking-[0.35em] text-gold-400">
                {{ __('Catalogue') }}
            </p>

            <h1 class="mt-3 font-display text-4xl leading-tight text-zinc-50 sm:text-5xl">
                {{ __('Products') }}
            </h1>

            <p class="mt-4 max-w-xl text-sm leading-relaxed text-zinc-400">
                {{ __('Every title on the shelves, with the price that is in force today. Setting a new price closes the old one and keeps it on the record.') }}
            </p>
        </div>

        <div class="flex flex-wrap gap-2">
            <flux:button variant="outline" color="amber" icon="tag" :href="route('catalogue.categories.index')" wire:navigate>
                {{ __('Categories') }}
            </flux:button>

            @can('create', App\Models\Product::class)
                <flux:button variant="primary" icon="plus" wire:click="$set('showCreateForm', true)">
                    {{ __('Add product') }}
                </flux:button>
            @endcan
        </div>
    </div>

    {{-- Catalogue summary --}}
    <flux:card class="lift">
        <flux:card.body>
            @php
                $summary = [
                    ['label' => __('Titles'), 'value' => $this->stats['total']],
                    ['label' => __('On sale'), 'value' => $this->stats['active']],
                    ['label' => __('Archived'), 'value' => $this->stats['archived']],
                    ['label' => __('Awaiting price'), 'value' => $this->stats['unpriced']],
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

    {{-- Add product --}}
    @if ($showCreateForm)
        <flux:card class="lift">
            <flux:card.header>
                <div class="flex items-start justify-between gap-4">
                    <div>
                        <flux:card.heading size="lg">{{ __('Add a title') }}</flux:card.heading>
                        <flux:card.subheading>{{ __('Give the book a stock code, a name and a shelf.') }}</flux:card.subheading>
                    </div>

                    <flux:button variant="ghost" size="sm" icon="x-mark" square wire:click="$set('showCreateForm', false)" />
                </div>
            </flux:card.header>

            <flux:card.body>
                <form wire:submit="createProduct" class="flex flex-col gap-4">

                    <div class="grid gap-4 sm:grid-cols-2">
                        <flux:input wire:model="sku" label="Stock code" placeholder="BK-1042" required />

                        <flux:input wire:model="name" label="Title" placeholder="The House at Riverton" required />
                    </div>

                    <flux:select wire:model="categoryId" label="Category">
                        <flux:select.option value="">{{ __('Not categorised') }}</flux:select.option>
                        @foreach ($this->categories as $option)
                            <flux:select.option value="{{ $option->id }}">{{ $option->name }}</flux:select.option>
                        @endforeach
                    </flux:select>

                    <flux:textarea wire:model="description" label="Description" rows="3" placeholder="A short note about this title." />

                    <flux:text size="sm" class="text-zinc-500">
                        {{ __('A price can be set as soon as the title is on the record. Products without a price are flagged on the list.') }}
                    </flux:text>

                    <div class="flex justify-end gap-2 pt-3">
                        <flux:button type="button" variant="ghost" wire:click="$set('showCreateForm', false)">
                            {{ __('Cancel') }}
                        </flux:button>

                        <flux:button type="submit" variant="primary">
                            {{ __('Add title') }}
                        </flux:button>
                    </div>
                </form>
            </flux:card.body>
        </flux:card>
    @endif

    {{-- Edit product --}}
    @if ($showEditForm)
        <flux:card class="lift">
            <flux:card.header>
                <div class="flex items-start justify-between gap-4">
                    <div>
                        <flux:card.heading size="lg">{{ __('Edit title') }}</flux:card.heading>
                        <flux:card.subheading>{{ __('Correct the details held against this book.') }}</flux:card.subheading>
                    </div>

                    <flux:button variant="ghost" size="sm" icon="x-mark" square wire:click="$set('showEditForm', false)" />
                </div>
            </flux:card.header>

            <flux:card.body>
                <form wire:submit="updateProduct" class="flex flex-col gap-4">

                    <div class="grid gap-4 sm:grid-cols-2">
                        <flux:input wire:model="editSku" label="Stock code" required />

                        <flux:input wire:model="editName" label="Title" required />
                    </div>

                    <flux:select wire:model="editCategoryId" label="Category">
                        <flux:select.option value="">{{ __('Not categorised') }}</flux:select.option>
                        @foreach ($this->categories as $option)
                            <flux:select.option value="{{ $option->id }}">{{ $option->name }}</flux:select.option>
                        @endforeach
                    </flux:select>

                    <flux:textarea wire:model="editDescription" label="Description" rows="3" />

                    <flux:text size="sm" class="text-zinc-500">
                        {{ __('Prices are kept separately so that the price history is never rewritten.') }}
                    </flux:text>

                    <div class="flex justify-end gap-2 pt-3">
                        <flux:button type="button" variant="ghost" wire:click="$set('showEditForm', false)">
                            {{ __('Cancel') }}
                        </flux:button>

                        <flux:button type="submit" variant="primary">
                            {{ __('Save changes') }}
                        </flux:button>
                    </div>
                </form>
            </flux:card.body>
        </flux:card>
    @endif

    {{-- Price history --}}
    @if ($showPriceForm && $this->pricingProduct)
        <flux:card class="lift">
            <flux:card.header>
                <div class="flex items-start justify-between gap-4">
                    <div>
                        <flux:card.heading size="lg">
                            {{ __('Price history') }} &middot; {{ $this->pricingProduct->name }}
                        </flux:card.heading>

                        <flux:card.subheading>
                            {{ __('Each price keeps its own window. A new price closes the one before it; nothing is ever erased.') }}
                        </flux:card.subheading>
                    </div>

                    <flux:button variant="ghost" size="sm" icon="x-mark" square wire:click="$set('showPriceForm', false)" />
                </div>
            </flux:card.header>

            <flux:card.body class="flex flex-col gap-6">
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead class="border-b border-zinc-900/10 bg-zinc-50/80 dark:border-white/10 dark:bg-white/5">
                            <tr>
                                <th class="px-5 py-3 text-[0.68rem] font-semibold uppercase tracking-[0.18em] text-zinc-500 dark:text-zinc-400">{{ __('Amount') }}</th>
                                <th class="px-5 py-3 text-[0.68rem] font-semibold uppercase tracking-[0.18em] text-zinc-500 dark:text-zinc-400">{{ __('From') }}</th>
                                <th class="px-5 py-3 text-[0.68rem] font-semibold uppercase tracking-[0.18em] text-zinc-500 dark:text-zinc-400">{{ __('Until') }}</th>
                                <th class="px-5 py-3 text-right text-[0.68rem] font-semibold uppercase tracking-[0.18em] text-zinc-500 dark:text-zinc-400">{{ __('State') }}</th>
                            </tr>
                        </thead>

                        <tbody class="divide-y divide-zinc-900/5 dark:divide-white/5">
                            @forelse ($this->pricingHistory as $price)
                                <tr wire:key="price-{{ $price->id }}">
                                    <td class="px-5 py-4 font-display text-lg text-gold-400">{{ $price->money()->format() }}</td>

                                    <td class="px-5 py-4 whitespace-nowrap text-zinc-500">{{ $price->effective_from->format('d M Y') }}</td>

                                    <td class="px-5 py-4 whitespace-nowrap text-zinc-500">{{ $price->effective_to?->format('d M Y') ?? __('Open') }}</td>

                                    <td class="px-5 py-4 text-right">
                                        @if ($price->isInEffect())
                                            <flux:badge color="emerald" variant="soft" size="sm">{{ __('In force') }}</flux:badge>
                                        @elseif (! $price->is_active)
                                            <flux:badge color="zinc" variant="soft" size="sm">{{ __('Superseded') }}</flux:badge>
                                        @else
                                            <flux:badge color="zinc" variant="soft" size="sm">{{ __('Historic') }}</flux:badge>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="4" class="px-5 py-10 text-center text-sm text-zinc-500">
                                        {{ __('This title has never been priced.') }}
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                <form wire:submit="setPrice" class="flex flex-col gap-4 sm:flex-row sm:items-end">
                    <div class="flex-1">
                        <flux:input
                            wire:model="priceAmount"
                            label="New price"
                            :description="__('Amount in '.config('app.currency').', for example 1500.00')"
                            placeholder="1500.00"
                            required
                        />
                    </div>

                    <div class="sm:w-56">
                        <flux:input wire:model="priceEffectiveFrom" type="date" label="Effective from" required />
                    </div>

                    <flux:button type="submit" variant="primary" icon="check">
                        {{ __('Record price') }}
                    </flux:button>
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
            <flux:select wire:model.live="categoryFilter">
                <flux:select.option value="">{{ __('All categories') }}</flux:select.option>
                @foreach ($this->categories as $option)
                    <flux:select.option value="{{ $option->id }}">{{ $option->name }}</flux:select.option>
                @endforeach
            </flux:select>
        </div>

        <div class="sm:w-48">
            <flux:select wire:model.live="statusFilter">
                <flux:select.option value="active">{{ __('On sale') }}</flux:select.option>
                <flux:select.option value="archived">{{ __('Archived') }}</flux:select.option>
                <flux:select.option value="all">{{ __('All titles') }}</flux:select.option>
            </flux:select>
        </div>
    </div>

    {{-- Product list --}}
    <flux:card body="flush">
        <flux:card.body>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">

                    <thead class="border-b border-zinc-900/10 bg-zinc-50/80 dark:border-white/10 dark:bg-white/5">
                        <tr>
                            <th class="px-5 py-3 text-[0.68rem] font-semibold uppercase tracking-[0.18em] text-zinc-500 dark:text-zinc-400">{{ __('Title') }}</th>
                            <th class="px-5 py-3 text-[0.68rem] font-semibold uppercase tracking-[0.18em] text-zinc-500 dark:text-zinc-400">{{ __('Category') }}</th>
                            <th class="px-5 py-3 text-[0.68rem] font-semibold uppercase tracking-[0.18em] text-zinc-500 dark:text-zinc-400">{{ __('Price in force') }}</th>
                            <th class="px-5 py-3 text-[0.68rem] font-semibold uppercase tracking-[0.18em] text-zinc-500 dark:text-zinc-400">{{ __('State') }}</th>
                            <th class="px-5 py-3 text-right text-[0.68rem] font-semibold uppercase tracking-[0.18em] text-zinc-500 dark:text-zinc-400">{{ __('Actions') }}</th>
                        </tr>
                    </thead>

                    <tbody class="divide-y divide-zinc-900/5 dark:divide-white/5">
                        @forelse ($this->products as $product)
                            @php
                                $price = $product->currentPrice();
                            @endphp

                            <tr wire:key="product-{{ $product->id }}" class="transition-colors hover:bg-gold-500/5">

                                <td class="px-5 py-4">
                                    <div class="min-w-0">
                                        <div class="truncate font-medium text-zinc-100">{{ $product->name }}</div>
                                        <div class="truncate text-xs text-zinc-500">{{ $product->sku }}</div>
                                    </div>
                                </td>

                                <td class="px-5 py-4">
                                    @if ($product->category)
                                        <flux:badge color="zinc" variant="soft" size="sm">{{ $product->category->name }}</flux:badge>
                                    @else
                                        <span class="text-xs text-zinc-500">{{ __('Uncategorised') }}</span>
                                    @endif
                                </td>

                                <td class="px-5 py-4">
                                    @if ($price)
                                        <span class="font-display text-lg text-gold-400">{{ $price->money()->format() }}</span>
                                    @else
                                        <flux:badge color="red" variant="soft" size="sm">{{ __('No price') }}</flux:badge>
                                    @endif
                                </td>

                                <td class="px-5 py-4">
                                    @if ($product->isArchived())
                                        <flux:badge color="zinc" variant="soft" size="sm">{{ __('Archived') }}</flux:badge>
                                    @else
                                        <flux:badge color="emerald" variant="soft" size="sm">{{ __('On sale') }}</flux:badge>
                                    @endif
                                </td>

                                <td class="px-5 py-4">
                                    <div class="flex items-center justify-end gap-1">
                                        @can('update', $product)
                                            <flux:button size="sm" variant="ghost" icon="pencil-square" wire:click="startEditing({{ $product->id }})" aria-label="{{ __('Edit') }}" />
                                        @endcan

                                        @can('create', App\Models\ProductPrice::class)
                                            <flux:button size="sm" variant="ghost" color="amber" icon="currency-dollar" wire:click="startPricing({{ $product->id }})" aria-label="{{ __('Set price') }}" />
                                        @endcan

                                        @can('archive', $product)
                                            @if ($product->isArchived())
                                                <flux:button size="sm" variant="ghost" icon="arrow-uturn-left" wire:click="restoreProduct({{ $product->id }})" aria-label="{{ __('Restore') }}" />
                                            @else
                                                <flux:button size="sm" variant="ghost" icon="archive-box" wire:click="archiveProduct({{ $product->id }})" aria-label="{{ __('Archive') }}" />
                                            @endif
                                        @endcan
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="px-5 py-14 text-center">
                                    <div class="flex flex-col items-center gap-2">
                                        <span class="flex size-10 items-center justify-center rounded-full border border-gold-500/30 bg-gold-500/10 text-gold-400">
                                            <flux:icon name="book-open" variant="outline" />
                                        </span>

                                        <div class="font-medium text-zinc-300">
                                            {{ __('No titles found.') }}
                                        </div>

                                        <div class="text-sm text-zinc-500">
                                            {{ __('Try a different search or filter.') }}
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
            {{ $this->products->links() }}
        </flux:card.footer>
    </flux:card>
</div>