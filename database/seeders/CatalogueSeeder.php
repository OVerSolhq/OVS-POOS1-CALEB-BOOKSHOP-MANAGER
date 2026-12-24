<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Product;
use App\Services\CatalogueService;
use Illuminate\Database\Seeder;

/**
 * A small demonstration catalogue so a fresh install has something to show.
 * It is safe to run more than once: nothing is duplicated.
 */
class CatalogueSeeder extends Seeder
{
    public function run(): void
    {
        $catalogue = app(CatalogueService::class);

        $shelves = $this->shelves($catalogue);

        foreach ($this->titles() as $title) {
            $product = Product::query()->where('sku', $title['sku'])->first();

            if (! $product) {
                $product = $catalogue->createProduct([
                    'sku' => $title['sku'],
                    'name' => $title['name'],
                    'description' => $title['description'],
                    'category_id' => $shelves[$title['category']]->id,
                ]);
            }

            if ($title['price'] !== null && $product->prices()->count() === 0) {
                $catalogue->setPrice($product, $title['price']);
            }

            if ($title['archived'] && ! $product->isArchived()) {
                $catalogue->archiveProduct($product);
            }
        }
    }

    /**
     * @return array<string, Category>
     */
    protected function shelves(CatalogueService $catalogue): array
    {
        $shelves = [];

        $literature = $this->shelf($catalogue, 'Literature', 'literature', 'The written word, told at length.');
        $shelves['Literature'] = $literature;

        foreach ([
            ['Fiction', 'fiction', 'Novels and short stories, told as they happened.'],
            ['Poetry', 'poetry', 'Verse, from the sonnet to the long poem.'],
        ] as [$name, $slug, $description]) {
            $shelves[$name] = $this->shelf($catalogue, $name, $slug, $description, $literature);
        }

        $shelves['Non-fiction'] = $this->shelf($catalogue, 'Non-fiction', 'non-fiction', 'Fact, argument and memoir.');
        $shelves['Children & Young Readers'] = $this->shelf($catalogue, 'Children & Young Readers', 'children-and-young-readers', 'Books for small readers and older siblings.');
        $shelves['Academic & Reference'] = $this->shelf($catalogue, 'Academic & Reference', 'academic-and-reference', 'Textbooks, dictionaries and works of reference.');

        return $shelves;
    }

    protected function shelf(
        CatalogueService $catalogue,
        string $name,
        string $slug,
        string $description,
        ?Category $parent = null,
    ): Category {
        $existing = Category::query()->where('slug', $slug)->first();

        if ($existing) {
            return $existing;
        }

        return $catalogue->createCategory([
            'name' => $name,
            'slug' => $slug,
            'description' => $description,
            'parent_id' => $parent?->id,
            'is_active' => true,
        ]);
    }

    /**
     * @return array<int, array{sku: string, name: string, description: string, category: string, price: string|null, archived: bool}>
     */
    protected function titles(): array
    {
        return [
            [
                'sku' => 'OVS-LIT-FIC-001',
                'name' => 'Things Fall Apart',
                'description' => 'Chinua Achebe. The first novel to be written in English by an African.',
                'category' => 'Fiction',
                'price' => '4500.00',
                'archived' => false,
            ],
            [
                'sku' => 'OVS-LIT-FIC-002',
                'name' => 'Half of a Yellow Sun',
                'description' => 'Chimamanda Ngozi Adichie. A family, a war and a country coming apart.',
                'category' => 'Fiction',
                'price' => '5250.00',
                'archived' => false,
            ],
            [
                'sku' => 'OVS-LIT-FIC-003',
                'name' => 'The Palm-Wine Drinkard',
                'description' => 'Amos Tutuola. A folk tale told in a voice nobody forgets.',
                'category' => 'Fiction',
                'price' => '3800.00',
                'archived' => true,
            ],
            [
                'sku' => 'OVS-LIT-POE-001',
                'name' => 'A Sting Like a Bee',
                'description' => 'Niyi Osundare. Poems that argue with the present tense.',
                'category' => 'Poetry',
                'price' => '4200.00',
                'archived' => false,
            ],
            [
                'sku' => 'OVS-NON-001',
                'name' => 'The Man Died',
                'description' => 'Wole Soyinka. Prison notes from the years that made a writer.',
                'category' => 'Non-fiction',
                'price' => '6000.00',
                'archived' => false,
            ],
            [
                'sku' => 'OVS-NON-002',
                'name' => 'Nigerian: A People United',
                'description' => 'V. W. Achebe. Federalism, and what the country owes its parts.',
                'category' => 'Non-fiction',
                'price' => '7500.00',
                'archived' => false,
            ],
            [
                'sku' => 'OVS-CHI-001',
                'name' => 'The Little Black Fish',
                'description' => 'A classic novel for young readers, and a book about keeping faith.',
                'category' => 'Children & Young Readers',
                'price' => '2900.00',
                'archived' => false,
            ],
            [
                'sku' => 'OVS-ACA-001',
                'name' => 'Introduction to Algorithms',
                'description' => 'Cormen, Leiserson, Rivest and Stein. The book every course points at.',
                'category' => 'Academic & Reference',
                'price' => '45000.00',
                'archived' => false,
            ],
            [
                'sku' => 'OVS-ACA-002',
                'name' => 'The Concise Oxford English Dictionary',
                'description' => 'One hundred thousand words and their histories.',
                'category' => 'Academic & Reference',
                'price' => '28500.00',
                'archived' => false,
            ],
            [
                'sku' => 'OVS-LIT-001',
                'name' => 'Season of Migration to the North',
                'description' => 'Tayeb Salih. Waiting on the price to be set before it goes on the shelf.',
                'category' => 'Literature',
                'price' => null,
                'archived' => false,
            ],
        ];
    }
}
