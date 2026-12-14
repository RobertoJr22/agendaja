<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Erros graves em produção: avisa a equipa (sininho + email, se ALERT_EMAIL estiver definido).
 * O mesmo erro só avisa uma vez por hora, para não encher a caixa.
 */
class ErrorAlert
{
    public static function notify(Throwable $e): void
    {
        if (! app()->isProduction()) {
            return;
        }

        try {
            $where = str_replace(base_path().DIRECTORY_SEPARATOR, '', $e->getFile()).':'.$e->getLine();
            if (! Cache::add('error-alert:'.md5(get_class($e).$where), 1, now()->addHour())) {
                return;
            }

            $title = 'Erro no AgendaJá: '.class_basename($e);
            $url = app()->runningInConsole() ? 'consola' : request()->method().' '.request()->fullUrl();
            $body = str($e->getMessage())->limit(200).' · '.$where.' · '.$url;

            Alerts::admins('exclamation-triangle', $title, $body, url('/admin'));

            if ($to = config('backup.alert_email')) {
                Mail::raw($body."\n\n".str($e->getTraceAsString())->limit(3000), fn ($m) => $m->to($to)->subject($title));
            }
        } catch (Throwable) {
            // Um alerta que falha nunca pode estragar mais nada.
        }
    }
}
