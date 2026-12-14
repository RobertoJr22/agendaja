<?php

namespace App\Console\Commands;

use App\Enums\AccountType;
use App\Models\Promotion;
use App\Models\User;
use App\Notifications\BirthdayGreeting;
use App\Support\Notify;
use App\Support\Promotions;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;

/** Todas as manhãs: parabéns a quem faz anos, com as ofertas de aniversário dos seus negócios. */
class SendBirthdayGreetings extends Command
{
    protected $signature = 'promotions:birthdays';

    protected $description = 'Envia os parabéns e as ofertas de aniversário aos clientes que fazem anos hoje';

    public function handle(): int
    {
        $today = today();
        $sent = 0;

        User::query()
            ->where('account_type', AccountType::Client)
            ->whereNotNull('birthday')
            ->whereMonth('birthday', $today->month) // o dia vê-se abaixo (29 de fevereiro passa a 28)
            ->where(fn (Builder $q) => $q->whereNull('birthday_greeted_on')->orWhereYear('birthday_greeted_on', '<', $today->year))
            ->lazyById(200)
            ->each(function (User $user) use ($today, &$sent) {
                if (! Promotions::birthdayIn($user, $today->year)->isSameDay($today)) {
                    return;
                }

                Notify::send($user, new BirthdayGreeting(self::offersFor($user)));
                $user->forceFill(['birthday_greeted_on' => $today])->save();
                $sent++;
            });

        $this->info("Parabéns enviados: {$sent}");

        return self::SUCCESS;
    }

    /** Ofertas de aniversário a valer nos negócios que a pessoa segue ou onde já marcou. */
    public static function offersFor(User $user)
    {
        return Promotion::query()->live()->with('business', 'type')
            ->whereHas('type', fn ($q) => $q->where('mechanic', 'birthday'))
            ->where(fn (Builder $q) => $q
                ->whereIn('business_id', $user->favorites()->whereNull('service_id')->select('business_id'))
                ->orWhereIn('business_id', $user->bookings()->select('business_id')))
            ->get();
    }
}
