<?php

namespace App\Livewire\Catalogue;

use App\Models\Category;
use App\Services\CatalogueService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Categories')]
class Categories extends Component
{
    public string $search = '';

    public bool $showCreateForm = false;

    public string $name = '';

    public string $slug = '';

    public string $description = '';

    public string $parentId = '';

    public string $status = 'active';

    public bool $showEditForm = false;

    public ?int $editingCategoryId = null;

    public string $editName = '';

    public string $editSlug = '';

    public string $editDescription = '';

    public string $editParentId = '';

    public string $editStatus = 'active';

    public function mount(): void
    {
        Gate::authorize('viewAny', Category::class);
    }

    /**
     * @return Collection<int, Category>
     */
    #[Computed]
    public function categories()
    {
        return Category::query()
            ->with('parent')
            ->withCount(['products', 'children'])
            ->when($this->search, function ($query) {
                $query->where('name', 'like', '%'.$this->search.'%');
            })
            ->orderBy('name')
            ->get();
    }

    /**
     * @return Collection<int, Category>
     */
    #[Computed]
    public function parentOptions()
    {
        return Category::query()
            ->when($this->editingCategoryId !== null, function ($query) {
                $query->where('id', '!=', $this->editingCategoryId);
            })
            ->orderBy('name')
            ->get();
    }

    /**
     * @return array<string, int>
     */
    #[Computed]
    public function stats(): array
    {
        return [
            'total' => Category::query()->count(),
            'active' => Category::query()->where('is_active', true)->count(),
            'nested' => Category::query()->whereNotNull('parent_id')->count(),
            'empty' => Category::query()->doesntHave('products')->count(),
        ];
    }

    public function createCategory(CatalogueService $catalogue): void
    {
        Gate::authorize('create', Category::class);

        /** @var array{name: string, slug: string, description: string|null, parentId: string, status: string} $validated */
        $validated = $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'slug' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'parentId' => [
                Rule::when(
                    $this->parentId === '',
                    ['nullable'],
                    ['integer', 'exists:categories,id'],
                ),
            ],
            'status' => ['required', Rule::in(['active', 'inactive'])],
        ]);

        $catalogue->createCategory([
            'name' => $validated['name'],
            'slug' => $validated['slug'],
            'description' => $validated['description'] === '' ? null : $validated['description'],
            'parent_id' => $validated['parentId'] === '' ? null : (int) $validated['parentId'],
            'is_active' => $validated['status'] === 'active',
        ]);

        $this->reset(['name', 'slug', 'description', 'parentId', 'status']);
        $this->showCreateForm = false;

        session()->flash('status', 'Category added to the catalogue.');
    }

    public function startEditing(int $categoryId): void
    {
        $category = Category::findOrFail($categoryId);

        Gate::authorize('update', $category);

        $this->editingCategoryId = $category->id;
        $this->editName = (string) $category->name;
        $this->editSlug = (string) $category->slug;
        $this->editDescription = (string) $category->description;
        $this->editParentId = $category->parent_id === null ? '' : (string) $category->parent_id;
        $this->editStatus = $category->is_active ? 'active' : 'inactive';

        $this->resetValidation();
        $this->showEditForm = true;
    }

    public function updateCategory(CatalogueService $catalogue): void
    {
        if ($this->editingCategoryId === null) {
            return;
        }

        $category = Category::findOrFail($this->editingCategoryId);

        Gate::authorize('update', $category);

        /** @var array{editName: string, editSlug: string, editDescription: string|null, editParentId: string, editStatus: string} $validated */
        $validated = $this->validate([
            'editName' => ['required', 'string', 'max:255'],
            'editSlug' => ['nullable', 'string', 'max:255'],
            'editDescription' => ['nullable', 'string', 'max:2000'],
            'editParentId' => [
                Rule::when(
                    $this->editParentId === '',
                    ['nullable'],
                    ['integer', 'exists:categories,id'],
                ),
            ],
            'editStatus' => ['required', Rule::in(['active', 'inactive'])],
        ]);

        $catalogue->updateCategory($category, [
            'name' => $validated['editName'],
            'slug' => $validated['editSlug'],
            'description' => $validated['editDescription'] === '' ? null : $validated['editDescription'],
            'parent_id' => $validated['editParentId'] === '' ? null : (int) $validated['editParentId'],
            'is_active' => $validated['editStatus'] === 'active',
        ]);

        $this->showEditForm = false;
        $this->reset([
            'editingCategoryId',
            'editName',
            'editSlug',
            'editDescription',
            'editParentId',
            'editStatus',
        ]);

        session()->flash('status', 'Category updated.');
    }

    public function deleteCategory(int $categoryId, CatalogueService $catalogue): void
    {
        $category = Category::findOrFail($categoryId);

        Gate::authorize('delete', $category);

        try {
            $catalogue->deleteCategory($category);
        } catch (ValidationException) {
            session()->flash(
                'error',
                'Move the sub-categories and products elsewhere before removing this one.'
            );

            return;
        }

        session()->flash('status', 'Category removed from the catalogue.');
    }
}
