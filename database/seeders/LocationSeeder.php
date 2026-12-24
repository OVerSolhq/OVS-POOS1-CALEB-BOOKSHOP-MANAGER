<?php

namespace Database\Seeders;

use App\Models\Location;
use Illuminate\Database\Seeder;

class LocationSeeder extends Seeder
{
    /**
     * The shop keeps its stock against a branch. The first branch is the
     * main store; further branches are added later without touching the
     * shape of the ledger.
     */
    public function run(): void
    {
        Location::updateOrCreate(
            ['code' => 'MAIN'],
            [
                'name' => 'Main Store',
                'is_active' => true,
            ],
        );
    }
}
