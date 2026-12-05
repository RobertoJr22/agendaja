<?php

namespace App\Providers;

use App\Actions\ClaimBookings;
use Illuminate\Auth\Events\Verified;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Ao confirmar o email, as marcações antigas (sem conta) com esse email passam para a conta Cliente.
        Event::listen(Verified::class, fn (Verified $event) => app(ClaimBookings::class)->byVerifiedEmail($event->user));
    }
}
