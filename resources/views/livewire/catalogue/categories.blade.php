<div class="flex flex-col gap-6">

    {{-- Page heading --}}
    <div class="flex flex-col gap-6 lg:flex-row lg:items-end lg:justify-between">
        <div>
            <p class="text-[0.7rem] font-semibold uppercase tracking-[0.35em] text-gold-400">
                {{ __('Catalogue') }}
            </p>

            <h1 class="mt-3 font-display text-4xl leading-tight text-zinc-50 sm:text-5xl">
                {{ __('Categories') }}
            </h1>

            <p class="mt-4 max-w-xl text-sm leading-relaxed text-zinc-400">
                {{ __('The shelves of the shop: a category may sit inside another, and every product is filed under one of them.') }}
            </p>
        </div>

        <div class="flex flex-wrap gap-2">
            <flux:button variant="outline" color="amber" icon="book-open" :href="route('catalogue.products.index')" wire:navigate>
                {{ __('Products') }}
            </flux:button>

            @can('create', App\Models\Category::class)
                <flux:button variant="primary" icon="plus" wire:click="$set('showCreateForm', true)">
                    {{ __('Add category') }}
                </flux:button>
            @endcan
        </div>
    </div>

    {{-- Summary --}}
    <flux:card class="lift">
        <flux:card.body>
            @php
                $summary = [
                    ['label' => __('Categories'), 'value' => $this->stats['total']],
                    ['label' => __('In use'), 'value' => $this->stats['active']],
                    ['label' => __('Nested'), 'value' => $this->stats['nested']],
                    ['label' => __('Holding nothing'), 'value' => $this->stats['empty']],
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

    {{-- Add category --}}
    @if ($showCreateForm)
        <flux:card class="lift">
            <flux:card.header>
                <div class="flex items-start justify-between gap-4">
                    <div>
                        <flux:card.heading size="lg">{{ __('Add a category') }}</flux:card.heading>
                        <flux:card.subheading>{{ __('Name the shelf, and say where it sits.') }}</flux:card.subheading>
                    </div>

                    <flux:button variant="ghost" size="sm" icon="x-mark" square wire:click="$set('showCreateForm', false)" />
                </div>
            </flux:card.header>

            <flux:card.body>
                <form wire:submit="createCategory" class="flex flex-col gap-4">

                    <div class="grid gap-4 sm:grid-cols-2">
                        <flux:input wire:model="name" label="Name" placeholder="Literature" required />

                        <flux:input wire:model="slug" label="Slug" description="Left blank, it is made from the name." placeholder="literature" />
                    </div>

                    <div class="grid gap-4 sm:grid-cols-2">
                        <flux:select wire:model="parentId" label="Sits under">
                            <flux:select.option value="">{{ __('Top level') }}</flux:select.option>
                            @foreach ($this->parentOptions as $option)
                                <flux:select.option value="{{ $option->id }}">{{ $option->name }}</flux:select.option>
                            @endforeach
                        </flux:select>

                        <flux:select wire:model="status" label="State">
                            <flux:select.option value="active">{{ __('In use') }}</flux:select.option>
                            <flux:select.option value="inactive">{{ __('Hidden') }}</flux:select.option>
                        </flux:select>
                    </div>

                    <flux:textarea wire:model="description" label="Description" rows="3" placeholder="A short note about this shelf." />

                    <div class="flex justify-end gap-2 pt-3">
                        <flux:button type="button" variant="ghost" wire:click="$set('showCreateForm', false)">
                            {{ __('Cancel') }}
                        </flux:button>

                        <flux:button type="submit" variant="primary">
                            {{ __('Add category') }}
                        </flux:button>
                    </div>
                </form>
            </flux:card.body>
        </flux:card>
    @endif

    {{-- Edit category --}}
    @if ($showEditForm)
        <flux:card class="lift">
            <flux:card.header>
                <div class="flex items-start justify-between gap-4">
                    <div>
                        <flux:card.heading size="lg">{{ __('Edit category') }}</flux:card.heading>
                        <flux:card.subheading>{{ __('Adjust the shelf, its place and its state.') }}</flux:card.subheading>
                    </div>

                    <flux:button variant="ghost" size="sm" icon="x-mark" square wire:click="$set('showEditForm', false)" />
                </div>
            </flux:card.header>

            <flux:card.body>
                <form wire:submit="updateCategory" class="flex flex-col gap-4">

                    <div class="grid gap-4 sm:grid-cols-2">
                        <flux:input wire:model="editName" label="Name" required />

                        <flux:input wire:model="editSlug" label="Slug" />
                    </div>

                    <div class="grid gap-4 sm:grid-cols-2">
                        <flux:select wire:model="editParentId" label="Sits under">
                            <flux:select.option value="">{{ __('Top level') }}</flux:select.option>
                            @foreach ($this->parentOptions as $option)
                                <flux:select.option value="{{ $option->id }}">{{ $option->name }}</flux:select.option>
                            @endforeach
                        </flux:select>

                        <flux:select wire:model="editStatus" label="State">
                            <flux:select.option value="active">{{ __('In use') }}</flux:select.option>
                            <flux:select.option value="inactive">{{ __('Hidden') }}</flux:select.option>
                        </flux:select>
                    </div>

                    <flux:textarea wire:model="editDescription" label="Description" rows="3" />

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

    {{-- Search --}}
    <div class="flex flex-col gap-3 sm:flex-row">
        <div class="flex-1">
            <flux:input wire:model.live.debounce.300ms="search" placeholder="Search categories..." icon="magnifying-glass" />
        </div>
    </div>

    {{-- Category list --}}
    <flux:card body="flush">
        <flux:card.body>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">

                    <thead class="border-b border-zinc-900/10 bg-zinc-50/80 dark:border-white/10 dark:bg-white/5">
                        <tr>
                            <th class="px-5 py-3 text-[0.68rem] font-semibold uppercase tracking-[0.18em] text-zinc-500 dark:text-zinc-400">{{ __('Category') }}</th>
                            <th class="px-5 py-3 text-[0.68rem] font-semibold uppercase tracking-[0.18em] text-zinc-500 dark:text-zinc-400">{{ __('Sits under') }}</th>
                            <th class="px-5 py-3 text-right text-[0.68rem] font-semibold uppercase tracking-[0.18em] text-zinc-500 dark:text-zinc-400">{{ __('Products') }}</th>
                            <th class="px-5 py-3 text-[0.68rem] font-semibold uppercase tracking-[0.18em] text-zinc-500 dark:text-zinc-400">{{ __('State') }}</th>
                            <th class="px-5 py-3 text-right text-[0.68rem] font-semibold uppercase tracking-[0.18em] text-zinc-500 dark:text-zinc-400">{{ __('Actions') }}</th>
                        </tr>
                    </thead>

                    <tbody class="divide-y divide-zinc-900/5 dark:divide-white/5">
                        @forelse ($this->categories as $category)
                            <tr wire:key="category-{{ $category->id }}" class="transition-colors hover:bg-gold-500/5">

                                <td class="px-5 py-4">
                                    <div class="min-w-0">
                                        <div class="truncate font-medium text-zinc-100">{{ $category->name }}</div>
                                        <div class="truncate text-xs text-zinc-500">
                                            {{ $category->slug }}
                                            @if ($category->description)
                                                &middot; {{ $category->description }}
                                            @endif
                                        </div>
                                    </div>
                                </td>

                                <td class="px-5 py-4">
                                    @if ($category->parent)
                                        <flux:badge color="zinc" variant="soft" size="sm">{{ $category->parent->name }}</flux:badge>
                                    @else
                                        <span class="text-xs text-zinc-500">{{ __('Top level') }}</span>
                                    @endif
                                </td>

                                <td class="px-5 py-4 text-right">
                                    <span class="font-display text-lg text-zinc-100">{{ $category->products_count }}</span>

                                    @if ($category->children_count > 0)
                                        <span class="text-xs text-zinc-500">+ {{ $category->children_count }} {{ __('sub') }}</span>
                                    @endif
                                </td>

                                <td class="px-5 py-4">
                                    @if ($category->is_active)
                                        <flux:badge color="emerald" variant="soft" size="sm">{{ __('In use') }}</flux:badge>
                                    @else
                                        <flux:badge color="zinc" variant="soft" size="sm">{{ __('Hidden') }}</flux:badge>
                                    @endif
                                </td>

                                <td class="px-5 py-4">
                                    <div class="flex items-center justify-end gap-1">
                                        @can('update', $category)
                                            <flux:button size="sm" variant="ghost" icon="pencil-square" wire:click="startEditing({{ $category->id }})" aria-label="{{ __('Edit') }}" />
                                        @endcan

                                        @can('delete', $category)
                                            <flux:button
                                                size="sm"
                                                variant="ghost"
                                                icon="trash"
                                                wire:click="deleteCategory({{ $category->id }})"
                                                wire:confirm="{{ __('Remove this category?') }}"
                                                aria-label="{{ __('Remove') }}"
                                            />
                                        @endcan
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="px-5 py-14 text-center">
                                    <div class="flex flex-col items-center gap-2">
                                        <span class="flex size-10 items-center justify-center rounded-full border border-gold-500/30 bg-gold-500/10 text-gold-400">
                                            <flux:icon name="tag" variant="outline" />
                                        </span>

                                        <div class="font-medium text-zinc-300">
                                            {{ __('No categories found.') }}
                                        </div>

                                        <div class="text-sm text-zinc-500">
                                            {{ __('Try a different search.') }}
                                        </div>
                                    </div>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>

                </table>
            </div>
        </flux:card.body>
    </flux:card>
</div>