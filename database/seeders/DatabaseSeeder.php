<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // Negócio de demonstração em /demo (entrar: demo@agendaja.test / demo1234).
        $this->call(DemoSeeder::class);
    }
}
