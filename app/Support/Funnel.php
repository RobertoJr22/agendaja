<?php

namespace App\Support;

use App\Models\Business;
use App\Models\FunnelEvent;
use Illuminate\Support\Str;
use Throwable;

/**
 * Mede até onde as pessoas chegam na marcação, para sabermos onde desistem.
 * Cada visita (por negócio e por dia) tem um código ao acaso guardado na sessão:
 * não se guarda quem é a pessoa, nem telefone, nem IP. Cada passo conta uma vez por visita.
 * O dono do negócio e os administradores não contam (estão a testar, não a marcar).
 */
class Funnel
{
    public static function hit(string $step, Business $business, string $model): void
    {
        $user = auth()->user();

        if ($user && ($user->is_admin || $user->id === $business->user_id)) {
            return;
        }

        try {
            FunnelEvent::query()->insertOrIgnore([
                'visit' => self::visit($business),
                'step' => $step,
                'business_id' => $business->id,
                'model' => $model,
                'day' => today()->toDateString(),
                'created_at' => now(),
            ]);
        } catch (Throwable $e) {
            report($e);
        }
    }

    /** O código da visita: o mesmo durante o dia (mesmo depois de entrar com o código ou com o Google). */
    private static function visit(Business $business): string
    {
        $key = 'funnel.'.$business->id;
        $saved = session($key);

        if (is_array($saved) && ($saved['day'] ?? null) === today()->toDateString()) {
            return $saved['visit'];
        }

        $visit = Str::random(32);
        session([$key => ['visit' => $visit, 'day' => today()->toDateString()]]);

        return $visit;
    }
}
