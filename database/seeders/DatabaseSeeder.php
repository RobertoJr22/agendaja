<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // Negócio de demonstração em /demo (entrar: demo@agendaja.test / demo1234).
        // Em produção só é criado com AGENDAJA_DEMO=true (config/agendaja.php).
        if (config('agendaja.demo')) {
            $this->call(DemoSeeder::class);
        }
    }
}
