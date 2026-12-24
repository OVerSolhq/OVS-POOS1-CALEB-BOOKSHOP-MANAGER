<?php

namespace App\Services;

use App\Models\Category;
use App\Models\Product;
use App\Models\ProductPrice;
use App\Support\Money;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class CatalogueService
{
    public function __construct(
        private readonly AuditLogger $audit,
    ) {}

    /**
     * Create a product and record the change in the audit trail.
     *
     * @param  array{sku: string, name: string, description?: string|null, category_id?: int|null, status?: string}  $attributes
     */
    public function createProduct(array $attributes): Product
    {
        return DB::transaction(function () use ($attributes): Product {
            $product = Product::create([
                'sku' => $attributes['sku'],
                'name' => $attributes['name'],
                'description' => $attributes['description'] ?? null,
                'category_id' => $attributes['category_id'] ?? null,
                'status' => $attributes['status'] ?? 'active',
            ]);

            $this->audit->log('product.created', $product, [], [
                'sku' => $product->sku,
                'name' => $product->name,
                'category_id' => $product->category_id,
            ]);

            return $product;
        });
    }

    /**
     * Update a product, keeping the audit trail in step.
     *
     * @param  array{sku: string, name: string, description?: string|null, category_id?: int|null, status?: string}  $attributes
     */
    public function updateProduct(Product $product, array $attributes): Product
    {
        return DB::transaction(function () use ($product, $attributes): Product {
            $before = [
                'sku' => $product->sku,
                'name' => $product->name,
                'description' => $product->description,
                'category_id' => $product->category_id,
                'status' => $product->status,
            ];

            $product->fill([
                'sku' => $attributes['sku'],
                'name' => $attributes['name'],
                'description' => $attributes['description'] ?? null,
                'category_id' => $attributes['category_id'] ?? null,
                'status' => $attributes['status'] ?? $product->status,
            ]);

            if ($product->isDirty()) {
                $product->save();

                $this->audit->log('product.updated', $product, $before, [
                    'sku' => $product->sku,
                    'name' => $product->name,
                    'description' => $product->description,
                    'category_id' => $product->category_id,
                    'status' => $product->status,
                ]);
            }

            return $product;
        });
    }

    /**
     * Take a product out of the catalogue without deleting its history.
     */
    public function archiveProduct(Product $product): Product
    {
        return DB::transaction(function () use ($product): Product {
            if ($product->isArchived()) {
                return $product;
            }

            $product->fill([
                'status' => 'archived',
                'archived_at' => now(),
            ])->save();

            $this->audit->log('product.archived', $product, ['status' => 'active'], ['status' => 'archived']);

            return $product;
        });
    }

    /**
     * Bring an archived product back into the catalogue.
     */
    public function restoreProduct(Product $product): Product
    {
        return DB::transaction(function () use ($product): Product {
            if (! $product->isArchived()) {
                return $product;
            }

            $product->fill([
                'status' => 'active',
                'archived_at' => null,
            ])->save();

            $this->audit->log('product.restored', $product, ['status' => 'archived'], ['status' => 'active']);

            return $product;
        });
    }

    /**
     * Create a category and record the change in the audit trail.
     *
     * @param  array{name: string, slug?: string|null, description?: string|null, parent_id?: int|null, is_active?: bool}  $attributes
     */
    public function createCategory(array $attributes): Category
    {
        return DB::transaction(function () use ($attributes): Category {
            $category = Category::create([
                'name' => $attributes['name'],
                'slug' => $this->uniqueSlug(($attributes['slug'] ?? '') ?: $attributes['name']),
                'description' => $attributes['description'] ?? null,
                'parent_id' => $attributes['parent_id'] ?? null,
                'is_active' => $attributes['is_active'] ?? true,
            ]);

            $this->audit->log('category.created', $category, [], [
                'name' => $category->name,
                'slug' => $category->slug,
                'parent_id' => $category->parent_id,
            ]);

            return $category;
        });
    }

    /**
     * Update a category, keeping the audit trail in step.
     *
     * @param  array{name: string, slug?: string|null, description?: string|null, parent_id?: int|null, is_active?: bool}  $attributes
     */
    public function updateCategory(Category $category, array $attributes): Category
    {
        return DB::transaction(function () use ($category, $attributes): Category {
            $before = [
                'name' => $category->name,
                'slug' => $category->slug,
                'parent_id' => $category->parent_id,
                'is_active' => $category->is_active,
            ];

            $category->fill([
                'name' => $attributes['name'],
                'slug' => $this->uniqueSlug(($attributes['slug'] ?? '') ?: $attributes['name'], $category->id),
                'description' => $attributes['description'] ?? null,
                'parent_id' => $attributes['parent_id'] ?? null,
                'is_active' => $attributes['is_active'] ?? $category->is_active,
            ]);

            if ($category->isDirty()) {
                $category->save();

                $this->audit->log('category.updated', $category, $before, [
                    'name' => $category->name,
                    'slug' => $category->slug,
                    'parent_id' => $category->parent_id,
                    'is_active' => $category->is_active,
                ]);
            }

            return $category;
        });
    }

    /**
     * Remove a category that holds nothing.
     *
     * @throws ValidationException
     */
    public function deleteCategory(Category $category): void
    {
        DB::transaction(function () use ($category): void {
            if ($category->children()->exists() || $category->products()->exists()) {
                throw ValidationException::withMessages([
                    'category' => 'Move the sub-categories and products elsewhere before removing this one.',
                ]);
            }

            $before = [
                'name' => $category->name,
                'slug' => $category->slug,
            ];

            $category->delete();

            $this->audit->log('category.deleted', $category, $before, []);
        });
    }

    /**
     * Record a new price for a product.
     *
     * Prices are versioned: a product may carry many price rows, but only one
     * is ever in force at a time. Recording a price closes the window of the
     * price it replaces, and supersedes any price that had been scheduled for
     * a later moment. No price row is ever edited or deleted.
     *
     * @throws InvalidArgumentException
     */
    public function setPrice(
        Product $product,
        string $amount,
        ?string $currency = null,
        ?CarbonInterface $effectiveFrom = null,
    ): ProductPrice {
        $money = Money::fromDecimal($amount, $currency);
        $from = $effectiveFrom ?? now();

        return DB::transaction(function () use ($product, $money, $from): ProductPrice {
            $product->prices()
                ->where('effective_from', '<=', $from)
                ->where(function ($query) use ($from) {
                    $query->whereNull('effective_to')
                        ->orWhere('effective_to', '>', $from);
                })
                ->get()
                ->each(function (ProductPrice $price) use ($from): void {
                    $price->fill(['effective_to' => $from])->save();
                });

            $product->prices()
                ->whereNull('effective_to')
                ->where('effective_from', '>', $from)
                ->get()
                ->each(function (ProductPrice $price): void {
                    $price->fill([
                        'is_active' => false,
                        'effective_to' => $price->effective_from,
                    ])->save();
                });

            $price = $product->prices()->create([
                'amount' => $money->amount,
                'currency' => $money->currency,
                'effective_from' => $from,
                'effective_to' => null,
                'is_active' => true,
                'created_by' => Auth::id(),
            ]);

            $this->audit->log('product.price_set', $product, [], [
                'amount' => $money->amount,
                'currency' => $money->currency,
                'effective_from' => $from->toDateTimeString(),
            ]);

            return $price;
        });
    }

    /**
     * A slug that no other category is already using.
     */
    protected function uniqueSlug(string $source, ?int $ignoreId = null): string
    {
        $base = Str::slug($source);

        if ($base === '') {
            $base = 'category';
        }

        $slug = $base;
        $suffix = 2;

        while (Category::query()
            ->where('slug', $slug)
            ->when($ignoreId !== null, fn ($query) => $query->where('id', '!=', $ignoreId))
            ->exists()
        ) {
            $slug = $base.'-'.$suffix;
            $suffix++;
        }

        return $slug;
    }
}
