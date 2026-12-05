<?php

namespace App\Actions;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\Business;
use App\Models\StaffMember;
use App\Models\User;
use App\Notifications\BookingConfirmed;
use App\Notifications\NewBookingForOwner;
use App\Services\Availability;
use App\Support\Notify;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Cria uma marcação feita pelo cliente na página pública (REGRAS.md §6).
 *
 * Tudo corre numa transação com o negócio bloqueado, para que dois clientes
 * a marcar ao mesmo tempo nunca fiquem com o mesmo horário.
 */
class CreateBooking
{
    /**
     * @param  array<int>  $serviceIds
     * @param  array{name: string, phone: string, email: string, notes?: ?string}  $customerData
     * @param  ?int  $staffId  funcionário escolhido pelo cliente; null = "Qualquer disponível"
     * @param  ?User  $user  conta Cliente que marca (a marcação online exige conta)
     */
    public function handle(Business $business, array $serviceIds, CarbonImmutable $startsAt, array $customerData, bool $rulesAccepted, ?int $staffId = null, ?User $user = null): Booking
    {
        if ($user && ! $user->isClient()) {
            throw ValidationException::withMessages(['account' => 'Está a usar uma conta Empresa. Para marcar, entre com uma conta Cliente.']);
        }

        if (! $rulesAccepted) {
            throw ValidationException::withMessages(['rules' => 'Tem de aceitar as regras do negócio para marcar.']);
        }

        $services = $business->services()->active()->whereIn('id', $serviceIds)->get();

        if ($services->isEmpty() || $services->count() !== count(array_unique($serviceIds))) {
            throw ValidationException::withMessages(['services' => 'Escolha pelo menos um serviço disponível.']);
        }

        $phone = self::normalizePhone($customerData['phone']);
        $duration = (int) $services->sum('duration_minutes');
        $startsAt = $startsAt->second(0);

        $booking = DB::transaction(function () use ($business, $services, $startsAt, $customerData, $phone, $duration, $staffId, $user) {
            // Bloqueia o negócio até ao fim da transação (MySQL); serializa marcações concorrentes.
            $business = Business::query()->lockForUpdate()->findOrFail($business->id);

            $customer = $business->customers()->firstOrNew(['phone' => $phone]);

            if ($customer->is_blocked) {
                throw ValidationException::withMessages([
                    'phone' => 'Não é possível marcar online com este número. Por favor contacte o negócio.',
                ]);
            }

            $customer->fill(['name' => $customerData['name'], 'email' => $customerData['email']])->save();

            $active = $customer->bookings()
                ->where('status', BookingStatus::Confirmed)
                ->where('starts_at', '>=', now())
                ->count();

            if ($active >= $business->max_active_bookings_per_phone) {
                throw ValidationException::withMessages([
                    'phone' => "Já tem {$active} marcação(ões) ativa(s), o máximo permitido. Cancele uma ou contacte o negócio.",
                ]);
            }

            $staff = self::candidateStaff($business, $services->pluck('id')->all(), $staffId);
            $availability = new Availability($business);
            $free = $availability->freeStaffAt($startsAt, $duration, $staff);

            if ($free->isEmpty()) {
                throw ValidationException::withMessages([
                    'slot' => 'Este horário acabou de ficar ocupado. Por favor escolha outro.',
                ]);
            }

            $booking = $business->bookings()->create([
                'customer_id' => $customer->id,
                'user_id' => $user?->id,
                'staff_member_id' => $availability->pickLeastBusy($free, $startsAt)->id,
                'staff_requested' => $staffId !== null,
                'code' => self::uniqueCode(),
                'manage_token' => Str::random(48),
                'starts_at' => $startsAt,
                'ends_at' => $startsAt->addMinutes($duration),
                'occupied_until' => $startsAt->addMinutes($duration + $business->buffer_minutes),
                'status' => BookingStatus::Confirmed,
                'notes' => ($customerData['notes'] ?? null) ?: null,
                'rules_accepted_at' => now(),
                'total_price' => $services->sum('price'),
            ]);

            $booking->items()->createMany(self::snapshot($services));

            return $booking;
        });

        // Emails só depois de a marcação estar gravada.
        $booking->load(['business.owner', 'customer', 'items']);
        Notify::send($booking->customer, new BookingConfirmed($booking));
        Notify::send($booking->business->owner, new NewBookingForOwner($booking));

        return $booking;
    }

    /**
     * Uma forma única por número, para contar faltas e limites corretamente:
     * "923 000 000", "+244 923-000-000" e "00244923000000" → "923000000".
     * Números estrangeiros ficam com o indicativo: "+351 912 345 678" → "+351912345678".
     */
    public static function normalizePhone(string $phone): string
    {
        $digits = preg_replace('/\D+/', '', $phone);
        $digits = preg_replace('/^00/', '', $digits);

        if (strlen($digits) === 12 && str_starts_with($digits, '244')) {
            return substr($digits, 3);
        }

        if (strlen($digits) === 9) {
            return $digits;
        }

        return '+'.$digits;
    }

    /**
     * Funcionários que podem fazer a marcação: o escolhido pelo cliente, ou
     * todos os ativos que fazem os serviços ("Qualquer disponível").
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, StaffMember>
     */
    public static function candidateStaff(Business $business, array $serviceIds, ?int $staffId): \Illuminate\Database\Eloquent\Collection
    {
        $staff = $business->eligibleStaff($serviceIds);

        if ($staffId !== null) {
            $staff = $staff->where('id', $staffId)->values();

            if ($staff->isEmpty()) {
                throw ValidationException::withMessages(['staff' => 'Este profissional não está disponível para os serviços escolhidos.']);
            }
        }

        if ($staff->isEmpty()) {
            throw ValidationException::withMessages(['services' => 'Nenhum profissional faz todos estes serviços juntos. Marque-os em separado.']);
        }

        return $staff;
    }

    public static function uniqueCode(): string
    {
        do {
            $code = 'AJ-'.random_int(1000, 999999);
        } while (Booking::where('code', $code)->exists());

        return $code;
    }

    /** Guarda nome, duração e preço do momento da marcação. */
    private static function snapshot(Collection $services): array
    {
        return $services->map(fn ($s) => [
            'service_id' => $s->id,
            'name' => $s->name,
            'duration_minutes' => $s->duration_minutes,
            'price' => $s->price,
        ])->all();
    }
}
