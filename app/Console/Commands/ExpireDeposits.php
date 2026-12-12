<?php

namespace App\Console\Commands;

use App\Actions\HandleDeposit;
use Illuminate\Console\Command;

/** Cancela as marcações cujo sinal não chegou a tempo, para a vaga ficar livre. */
class ExpireDeposits extends Command
{
    protected $signature = 'bookings:expire-deposits';

    protected $description = 'Cancela as marcações sem comprovativo do sinal depois do prazo';

    public function handle(HandleDeposit $deposits): int
    {
        $this->info('Marcações canceladas por falta de sinal: '.$deposits->expireOverdue().'.');

        return self::SUCCESS;
    }
}
