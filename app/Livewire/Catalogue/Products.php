<?php

namespace App\Livewire\Catalogue;

use App\Models\Category;
use App\Models\Product;
use App\Models\ProductPrice;
use App\Services\CatalogueService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use InvalidArgumentException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app')]
#[Title('Products')]
class Products extends Component
{
    use WithPagination;

    public string $search = '';

    public string $categoryFilter = '';

    public string $statusFilter = 'active';

    public bool $showCreateForm = false;

    public string $sku = '';

    public string $name = '';

    public string $description = '';

    public string $categoryId = '';

    public bool $showEditForm = false;

    public ?int $editingProductId = null;

    public string $editSku = '';

    public string $editName = '';

    public string $editDescription = '';

    public string $editCategoryId = '';

    public bool $showPriceForm = false;

    public ?int $pricingProductId = null;

    public string $priceAmount = '';

    public string $priceEffectiveFrom = '';

    public function mount(): void
    {
        Gate::authorize('viewAny', Product::class);
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedCategoryFilter(): void
    {
        $this->resetPage();
    }

    public function updatedStatusFilter(): void
    {
        $this->resetPage();
    }

    /**
     * @return LengthAwarePaginator<int, Product>
     */
    #[Computed]
    public function products()
    {
        return Product::query()
            ->with(['category', 'prices'])
            ->when($this->search, function ($query) {
                $query->where(function ($q) {
                    $q->where('name', 'like', '%'.$this->search.'%')
                        ->orWhere('sku', 'like', '%'.$this->search.'%')
                        ->orWhere('description', 'like', '%'.$this->search.'%');
                });
            })
            ->when($this->categoryFilter !== '', function ($query) {
                $query->where('category_id', $this->categoryFilter);
            })
            ->when($this->statusFilter !== 'all', function ($query) {
                $query->where('status', $this->statusFilter);
            })
            ->latest()
            ->paginate(12);
    }

    /**
     * @return array<string, int>
     */
    #[Computed]
    public function stats(): array
    {
        return [
            'total' => Product::query()->count(),
            'active' => Product::query()->where('status', 'active')->count(),
            'archived' => Product::query()->where('status', 'archived')->count(),
            'unpriced' => Product::query()->whereDoesntHave('prices')->count(),
        ];
    }

    /**
     * @return Collection<int, Category>
     */
    #[Computed]
    public function categories()
    {
        return Category::query()
            ->orderBy('name')
            ->get();
    }

    public function createProduct(CatalogueService $catalogue): void
    {
        Gate::authorize('create', Product::class);

        $this->sku = strtoupper(trim($this->sku));

        /** @var array{sku: string, name: string, description: string|null, categoryId: string} $validated */
        $validated = $this->validate([
            'sku' => ['required', 'string', 'max:255', Rule::unique('products', 'sku')],
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'categoryId' => [
                Rule::when(
                    $this->categoryId === '',
                    ['nullable'],
                    ['integer', 'exists:categories,id'],
                ),
            ],
        ]);

        $catalogue->createProduct([
            'sku' => $validated['sku'],
            'name' => $validated['name'],
            'description' => $validated['description'] === '' ? null : $validated['description'],
            'category_id' => $validated['categoryId'] === '' ? null : (int) $validated['categoryId'],
        ]);

        $this->reset(['sku', 'name', 'description', 'categoryId']);
        $this->showCreateForm = false;
        $this->resetPage();

        session()->flash('status', 'Product added to the catalogue.');
    }

    public function startEditing(int $productId): void
    {
        $product = Product::findOrFail($productId);

        Gate::authorize('update', $product);

        $this->editingProductId = $product->id;
        $this->editSku = (string) $product->sku;
        $this->editName = (string) $product->name;
        $this->editDescription = (string) $product->description;
        $this->editCategoryId = $product->category_id === null ? '' : (string) $product->category_id;

        $this->resetValidation();
        $this->showEditForm = true;
    }

    public function updateProduct(CatalogueService $catalogue): void
    {
        if ($this->editingProductId === null) {
            return;
        }

        $product = Product::findOrFail($this->editingProductId);

        Gate::authorize('update', $product);

        $this->editSku = strtoupper(trim($this->editSku));

        /** @var array{editSku: string, editName: string, editDescription: string|null, editCategoryId: string} $validated */
        $validated = $this->validate([
            'editSku' => ['required', 'string', 'max:255', Rule::unique('products', 'sku')->ignore($product->id)],
            'editName' => ['required', 'string', 'max:255'],
            'editDescription' => ['nullable', 'string', 'max:2000'],
            'editCategoryId' => [
                Rule::when(
                    $this->editCategoryId === '',
                    ['nullable'],
                    ['integer', 'exists:categories,id'],
                ),
            ],
        ]);

        $catalogue->updateProduct($product, [
            'sku' => $validated['editSku'],
            'name' => $validated['editName'],
            'description' => $validated['editDescription'] === '' ? null : $validated['editDescription'],
            'category_id' => $validated['editCategoryId'] === '' ? null : (int) $validated['editCategoryId'],
        ]);

        $this->showEditForm = false;
        $this->reset(['editingProductId', 'editSku', 'editName', 'editDescription', 'editCategoryId']);

        session()->flash('status', 'Product updated.');
    }

    public function archiveProduct(int $productId, CatalogueService $catalogue): void
    {
        $product = Product::findOrFail($productId);

        Gate::authorize('archive', $product);

        $catalogue->archiveProduct($product);

        session()->flash('status', 'Product archived and withdrawn from the catalogue.');
    }

    public function restoreProduct(int $productId, CatalogueService $catalogue): void
    {
        $product = Product::findOrFail($productId);

        Gate::authorize('archive', $product);

        $catalogue->restoreProduct($product);

        session()->flash('status', 'Product restored to the catalogue.');
    }

    public function startPricing(int $productId): void
    {
        $product = Product::findOrFail($productId);

        Gate::authorize('create', ProductPrice::class);

        $this->pricingProductId = $product->id;
        $this->priceAmount = '';
        $this->priceEffectiveFrom = now()->toDateString();

        $this->resetValidation();
        $this->showPriceForm = true;
    }

    public function setPrice(CatalogueService $catalogue): void
    {
        if ($this->pricingProductId === null) {
            return;
        }

        $product = Product::findOrFail($this->pricingProductId);

        Gate::authorize('create', ProductPrice::class);

        $this->priceAmount = str_replace(',', '', trim($this->priceAmount));

        /** @var array{priceAmount: string, priceEffectiveFrom: string} $validated */
        $validated = $this->validate([
            'priceAmount' => ['required', 'string', 'regex:/^\d{1,12}(\.\d{1,2})?$/'],
            'priceEffectiveFrom' => ['required', 'date'],
        ]);

        try {
            $catalogue->setPrice(
                $product,
                $validated['priceAmount'],
                (string) config('app.currency', 'NGN'),
                Carbon::parse($validated['priceEffectiveFrom'])->startOfDay(),
            );
        } catch (InvalidArgumentException $exception) {
            $this->addError('priceAmount', $exception->getMessage());

            return;
        }

        $this->showPriceForm = false;
        $this->reset(['pricingProductId', 'priceAmount', 'priceEffectiveFrom']);

        session()->flash('status', 'A new price is now in force for this title.');
    }

    /**
     * @return ?Product
     */
    #[Computed]
    public function pricingProduct()
    {
        if ($this->pricingProductId === null) {
            return null;
        }

        return Product::query()
            ->with('prices')
            ->find($this->pricingProductId);
    }

    /**
     * @return Collection<int, ProductPrice>
     */
    #[Computed]
    public function pricingHistory()
    {
        return ProductPrice::query()
            ->where('product_id', $this->pricingProductId ?? 0)
            ->orderByDesc('effective_from')
            ->get();
    }
}
