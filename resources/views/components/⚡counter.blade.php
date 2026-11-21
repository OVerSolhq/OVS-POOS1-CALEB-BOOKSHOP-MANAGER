
<?php

use Livewire\Component;
use Livewire\Attributes\Layout;

new #[Layout('layouts.practice')] class extends Component
{
    public int $count = 0;

    public function increment(): void
    {
        $this->count++;
    }

    public function decrement(): void
    {
        $this->count--;
    }
};
?>

<div class="p-8 text-center">
    <h1 class="mb-4 text-2xl font-bold">
        My First Livewire Counter
    </h1>

    <p class="mb-6 text-4xl font-bold">
        {{ $count }}
    </p>

    <div class="flex justify-center gap-4">
        <button
            wire:click="decrement"
            class="rounded bg-red-600 px-5 py-2 text-white">
            Decrease
        </button>

        <button
            wire:click="increment"
            class="rounded bg-blue-600 px-5 py-2 text-white">
            Increase
        </button>
    </div>
</div>
