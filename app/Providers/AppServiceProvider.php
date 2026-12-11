<?php

namespace App\Providers;

use App\Actions\ClaimBookings;
use App\Services\Messaging\ArrayMessenger;
use App\Services\Messaging\LogMessenger;
use App\Services\Messaging\Messenger;
use App\Services\Messaging\TwilioMessenger;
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
        // Windows (desenvolvimento): o OpenSSL do PHP precisa do openssl.cnf para criar chaves EC (notificações push).
        if (PHP_OS_FAMILY === 'Windows' && ! getenv('OPENSSL_CONF') && is_file($cnf = dirname(PHP_BINARY).'/extras/ssl/openssl.cnf')) {
            putenv('OPENSSL_CONF='.$cnf);
        }

        // SMS/WhatsApp: o driver vem de config/messaging.php.
        $this->app->singleton(Messenger::class, fn () => match (config('messaging.driver')) {
            'twilio' => new TwilioMessenger(config('messaging.twilio'), config('messaging.channel'), config('messaging.sms_plain_text')),
            'array' => new ArrayMessenger,
            default => new LogMessenger,
        });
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
