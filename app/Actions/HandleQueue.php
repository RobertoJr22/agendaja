<?php

namespace App\Actions;

use App\Models\Business;
use App\Models\QueueEntry;
use App\Models\User;
use App\Notifications\QueueTurn;
use App\Support\Notify;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Fila virtual ao vivo:
 * - o dono abre a fila; o cliente (com conta) entra pelo telemóvel e escolhe o serviço, se quiser;
 * - o dono chama o próximo, marca «Atendido» ou «Não apareceu» e pode juntar quem chega sem telemóvel;
 * - o cliente recebe um aviso quando tem 2 pessoas à frente e quando é chamado;
 * - o tempo de espera é a soma da duração dos serviços à frente, a dividir pelos profissionais.
 */
class HandleQueue
{
    /** Máximo de pessoas à espera ao mesmo tempo. */
    public const MAX_WAITING = 40;

    /** Avisa «Está quase» quando faltam estas pessoas à frente. */
    public const SOON_AHEAD = 2;

    public function setOpen(Business $business, bool $open): void
    {
        $business->forceFill(['queue_open' => $open])->save();
    }

    public function join(Business $business, User $user, ?int $serviceId = null): QueueEntry
    {
        if (! $user->isClient()) {
            throw ValidationException::withMessages(['queue' => 'Está a usar uma conta Empresa. Para entrar na fila, use uma conta Cliente.']);
        }

        // Já está na fila: devolve a mesma senha.
        if ($current = $business->queueEntries()->active()->where('user_id', $user->id)->first()) {
            return $current;
        }

        return $this->add($business, $user->name, $serviceId, $user);
    }

    /** Quem chega ao balcão sem telemóvel: o dono junta-o à fila pelo nome. */
    public function addWalkIn(Business $business, string $name, ?int $serviceId = null): QueueEntry
    {
        $name = trim($name);

        if ($name === '') {
            throw ValidationException::withMessages(['walkInName' => 'Escreva o nome.']);
        }

        return $this->add($business, $name, $serviceId, null, ownerAdds: true);
    }

    public function callNext(Business $business): ?QueueEntry
    {
        $next = $business->queueEntries()->active()->where('status', QueueEntry::WAITING)->orderBy('number')->first();

        return $next ? $this->call($next) : null;
    }

    public function call(QueueEntry $entry): QueueEntry
    {
        if (! $entry->isWaiting()) {
            return $entry;
        }

        $entry->forceFill(['status' => QueueEntry::CALLED, 'called_at' => now()])->save();

        if ($entry->user) {
            Notify::send($entry->user, new QueueTurn($entry, 'now'));
        }

        $this->warnSoon($entry->business);

        return $entry;
    }

    /** Atendido ou não apareceu. */
    public function finish(QueueEntry $entry, string $status): QueueEntry
    {
        if (! $entry->isCalled()) {
            return $entry; // só quem foi chamado é atendido ou falta
        }

        $entry->forceFill(['status' => $status === QueueEntry::NO_SHOW ? QueueEntry::NO_SHOW : QueueEntry::SERVED, 'done_at' => now()])->save();
        $this->warnSoon($entry->business);

        return $entry;
    }

    /** O cliente sai da fila. */
    public function leave(QueueEntry $entry): void
    {
        if ($entry->isActive()) {
            $entry->forceFill(['status' => QueueEntry::LEFT, 'done_at' => now()])->save();
            $this->warnSoon($entry->business);
        }
    }

    /** Pessoas à espera antes desta. */
    public function ahead(QueueEntry $entry): int
    {
        return $entry->isWaiting()
            ? $entry->business->queueEntries()->active()->where('status', QueueEntry::WAITING)->where('number', '<', $entry->number)->count()
            : 0;
    }

    /** Minutos de espera para esta pessoa (ou para quem entrar agora, sem $entry). */
    public function waitMinutes(Business $business, ?QueueEntry $entry = null): int
    {
        $active = $business->queueEntries()->active()->with('service')->orderBy('number')->get();
        $default = $this->defaultMinutes($business);

        $minutes = $active
            ->filter(fn (QueueEntry $e) => $entry === null || $e->number < $entry->number)
            ->sum(function (QueueEntry $e) use ($default) {
                $duration = $e->service?->duration_minutes ?: $default;

                // Quem já foi chamado está a ser atendido: conta metade.
                return $e->isCalled() ? $duration / 2 : $duration;
            });

        $staff = max(1, $business->staffMembers()->active()->count());

        return (int) (ceil($minutes / $staff / 5) * 5);
    }

    private function add(Business $business, string $name, ?int $serviceId, ?User $user, bool $ownerAdds = false): QueueEntry
    {
        if ($serviceId !== null && ! $business->services()->active()->whereKey($serviceId)->exists()) {
            $serviceId = null;
        }

        $entry = DB::transaction(function () use ($business, $name, $serviceId, $user, $ownerAdds) {
            $business = Business::query()->lockForUpdate()->findOrFail($business->id);

            if (! $business->queue_open && ! $ownerAdds) {
                throw ValidationException::withMessages(['queue' => 'A fila está fechada de momento.']);
            }

            if ($business->queueEntries()->active()->where('status', QueueEntry::WAITING)->count() >= self::MAX_WAITING) {
                throw ValidationException::withMessages(['queue' => 'A fila está cheia. Tente mais tarde.']);
            }

            return $business->queueEntries()->create([
                'user_id' => $user?->id,
                'service_id' => $serviceId,
                'name' => mb_substr($name, 0, 80),
                'token' => Str::random(32),
                'number' => (int) $business->queueEntries()->where('created_at', '>=', today())->max('number') + 1,
                'status' => QueueEntry::WAITING,
            ]);
        });

        // Quem entra já perto da frente não precisa do aviso «Está quase».
        if ($this->ahead($entry) <= self::SOON_AHEAD) {
            $entry->forceFill(['soon_notified_at' => now()])->save();
        }

        return $entry;
    }

    /** Avisa quem passou a ter só 2 pessoas à frente (uma vez). */
    private function warnSoon(Business $business): void
    {
        $business->queueEntries()->active()->where('status', QueueEntry::WAITING)->orderBy('number')
            ->limit(self::SOON_AHEAD + 1)->with('user')->get()
            ->each(function (QueueEntry $entry) {
                if (! $entry->soon_notified_at) {
                    $entry->forceFill(['soon_notified_at' => now()])->save();

                    if ($entry->user) {
                        Notify::send($entry->user, new QueueTurn($entry, 'soon'));
                    }
                }
            });
    }

    /** Duração por pessoa quando não escolheu serviço: a média dos serviços (ou 30 min). */
    private function defaultMinutes(Business $business): int
    {
        return (int) round($business->services()->active()->avg('duration_minutes') ?: 30);
    }
}
