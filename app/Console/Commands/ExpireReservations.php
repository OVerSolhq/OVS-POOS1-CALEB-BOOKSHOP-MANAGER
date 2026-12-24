<?php

namespace App\Console\Commands;

use App\Services\ReservationService;
use Illuminate\Console\Command;

class ExpireReservations extends Command
{
    protected $signature = 'reservations:expire';

    protected $description = 'Release reservations whose hold has run out.';

    public function handle(ReservationService $reservations): int
    {
        $released = $reservations->expireDue();

        $this->info($released.' reservation(s) released.');

        return self::SUCCESS;
    }
}
