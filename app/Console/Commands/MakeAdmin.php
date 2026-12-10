<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;

/** Dá (ou tira) acesso ao painel de administração: php artisan app:admin email@exemplo.ao [--remove] */
class MakeAdmin extends Command
{
    protected $signature = 'app:admin {email : Email da conta} {--remove : Tirar o acesso}';

    protected $description = 'Dá ou tira o acesso ao painel de administração (/admin)';

    public function handle(): int
    {
        $user = User::query()->where('email', $this->argument('email'))->first();

        if (! $user) {
            $this->error('Não existe nenhuma conta com esse email.');

            return self::FAILURE;
        }

        $user->forceFill(['is_admin' => ! $this->option('remove')])->save();
        $this->info($user->is_admin ? "{$user->name} já pode entrar em /admin." : "{$user->name} deixou de ter acesso a /admin.");

        return self::SUCCESS;
    }
}
