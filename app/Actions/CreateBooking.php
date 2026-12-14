<?php

namespace App\Actions;

use App\Enums\BookingStatus;
use App\Enums\ServiceLocation;
use App\Models\Booking;
use App\Models\Business;
use App\Models\StaffMember;
use App\Models\User;
use App\Notifications\BookingConfirmed;
use App\Notifications\NewBookingForOwner;
use App\Services\Availability;
use App\Support\Notify;
use App\Support\Promotions;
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
    /** Máximo de pessoas numa marcação em grupo. */
    public const MAX_PEOPLE = 4;

    /**
     * @param  array<int>  $serviceIds
     * @param  array{name: string, phone: string, email: string, notes?: ?string}  $customerData
     * @param  ?int  $staffId  funcionário escolhido pelo cliente; null = "Qualquer disponível"
     * @param  ?User  $user  conta Cliente que marca (a marcação online exige conta)
     * @param  ?array{municipality: string, neighborhood: string, address: string, landmark?: ?string}  $home  morada, se for ao domicílio
     */
    public function handle(Business $business, array $serviceIds, CarbonImmutable $startsAt, array $customerData, bool $rulesAccepted, ?int $staffId = null, ?User $user = null, ?array $home = null, ?int $dealId = null, int $people = 1, array $guestNames = []): Booking
    {
        if ($user && ! $user->isClient()) {
            throw ValidationException::withMessages(['account' => 'Está a usar uma conta Empresa. Para marcar, entre com uma conta Cliente.']);
        }

        if (! $rulesAccepted) {
            throw ValidationException::withMessages(['rules' => 'Tem de aceitar as regras do negócio para marcar.']);
        }

        $people = max(1, min(self::MAX_PEOPLE, $people));

        if ($people > 1 && ($home || $staffId !== null)) {
            throw ValidationException::withMessages(['people' => 'Marcações em grupo são no local e com qualquer profissional disponível.']);
        }

        $services = $business->services()->active()->whereIn('id', $serviceIds)->get();

        if ($services->isEmpty() || $services->count() !== count(array_unique($serviceIds))) {
            throw ValidationException::withMessages(['services' => 'Escolha pelo menos um serviço disponível.']);
        }

        $place = $home ? ServiceLocation::Home : ServiceLocation::OnSite;
        self::ensurePlaceAllowed($business, $services, $place, $home);

        $phone = self::normalizePhone($customerData['phone']);
        $duration = (int) $services->sum('duration_minutes');
        $startsAt = $startsAt->second(0);
        $fee = $place === ServiceLocation::Home ? $business->homeFee() : 0.0;

        $booking = DB::transaction(function () use ($business, $services, $startsAt, $customerData, $phone, $duration, $staffId, $user, $place, $home, $fee, $dealId, $people, $guestNames) {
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
                ->whereNull('guest_name') // um grupo conta como uma marcação
                ->count();

            if ($active >= $business->max_active_bookings_per_phone) {
                throw ValidationException::withMessages([
                    'phone' => "Já tem {$active} marcação(ões) ativa(s), o máximo permitido. Cancele uma ou contacte o negócio.",
                ]);
            }

            $staff = self::candidateStaff($business, $services->pluck('id')->all(), $staffId);
            $availability = (new Availability($business))->withTravel($business->travelMinutesFor($place));
            $free = $availability->freeStaffAt($startsAt, $duration, $staff);

            if ($free->count() < $people) {
                throw ValidationException::withMessages([
                    'slot' => $people > 1
                        ? "Já não há {$people} profissionais livres a esta hora. Por favor escolha outra."
                        : 'Este horário acabou de ficar ocupado. Por favor escolha outro.',
                ]);
            }

            $mainStaff = $availability->pickLeastBusy($free, $startsAt);
            $groupCode = $people > 1 ? Str::upper(Str::random(8)) : null;

            // Vaga de última hora: desconto no serviço da vaga, e a vaga fica marcada (só uma pessoa a usa).
            $deal = $dealId ? $business->deals()->lockForUpdate()->find($dealId) : null;
            $deal = PublishDeal::appliesTo($deal, $business, $services->pluck('id')->all(), $startsAt) ? $deal : null;
            $discount = $deal ? round((float) $services->firstWhere('id', $deal->service_id)->price * (int) $deal->discount_percent / 100, 2) : 0.0;
            $deal?->forceFill(['taken_at' => now()])->save();

            // Promoção do negócio: a que dá mais ao cliente. Não junta com o desconto de uma vaga.
            $promo = $deal ? null : Promotions::best($business, $customer, $user, $startsAt, $services);
            $promoDiscount = $promo['discount'] ?? 0.0;

            $booking = $business->bookings()->create([
                'customer_id' => $customer->id,
                'user_id' => $user?->id,
                'deal_id' => $deal?->id,
                'promotion_id' => $promo['promotion']->id ?? null,
                'promo_discount' => $promoDiscount,
                'discount' => $discount,
                'staff_member_id' => $mainStaff->id,
                'group_code' => $groupCode,
                'staff_requested' => $staffId !== null,
                'code' => self::uniqueCode(),
                'manage_token' => Str::random(48),
                'starts_at' => $startsAt,
                'ends_at' => $startsAt->addMinutes($duration),
                'occupied_until' => $availability->occupancy($startsAt, $duration)[1],
                'location' => $place,
                'travel_minutes' => $business->travelMinutesFor($place),
                'travel_fee' => $fee,
                'home_municipality' => $home['municipality'] ?? null,
                'home_neighborhood' => $home['neighborhood'] ?? null,
                'home_address' => $home['address'] ?? null,
                'home_landmark' => ($home['landmark'] ?? null) ?: null,
                'status' => BookingStatus::Confirmed,
                'notes' => ($customerData['notes'] ?? null) ?: null,
                'rules_accepted_at' => now(),
                'total_price' => $services->sum('price') + $fee - $discount - $promoDiscount, // inclui a deslocação e tira os descontos
            ]);

            $booking->items()->createMany(self::snapshot($services));

            // Grupo: uma marcação por acompanhante, cada uma com outro profissional livre.
            $taken = [$mainStaff->id];

            for ($i = 1; $i < $people; $i++) {
                $member = $availability->pickLeastBusy($free->whereNotIn('id', $taken)->values(), $startsAt);
                $taken[] = $member->id;
                $guest = mb_substr(trim((string) ($guestNames[$i - 1] ?? '')), 0, 80) ?: 'Acompanhante '.$i;

                $mate = $business->bookings()->create([
                    'customer_id' => $customer->id,
                    'staff_member_id' => $member->id,
                    'group_code' => $groupCode,
                    'guest_name' => $guest,
                    'code' => self::uniqueCode(),
                    'manage_token' => Str::random(48),
                    'starts_at' => $startsAt,
                    'ends_at' => $startsAt->addMinutes($duration),
                    'occupied_until' => $availability->occupancy($startsAt, $duration)[1],
                    'location' => $place,
                    'travel_minutes' => 0,
                    'travel_fee' => 0,
                    'status' => BookingStatus::Confirmed,
                    'notes' => 'Grupo de '.$people.' com '.$customerData['name'].'.',
                    'rules_accepted_at' => now(),
                    'total_price' => $services->sum('price'),
                ]);
                $mate->items()->createMany(self::snapshot($services));
            }

            // Sinal: sobre o valor de todo o grupo, pedido a quem marcou.
            $groupTotal = (float) $booking->total_price + ($people - 1) * (float) $services->sum('price');
            $booking->fill(HandleDeposit::fieldsFor($business, $groupTotal, $startsAt))->save();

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

    /**
     * Todos os serviços têm de se fazer no sítio escolhido; ao domicílio, o
     * negócio tem de atender o município e a morada tem de estar indicada.
     */
    public static function ensurePlaceAllowed(Business $business, Collection $services, ServiceLocation $place, ?array $home): void
    {
        if (! in_array($place, ServiceLocation::common($services->pluck('location')), true)) {
            throw ValidationException::withMessages(['location' => $place === ServiceLocation::Home
                ? 'Algum destes serviços não se faz ao domicílio.'
                : 'Algum destes serviços só se faz ao domicílio.']);
        }

        if ($place !== ServiceLocation::Home) {
            return;
        }

        if (blank($home['address'] ?? null) || blank($home['neighborhood'] ?? null)) {
            throw ValidationException::withMessages(['home_address' => 'Indique a morada onde quer ser atendido.']);
        }

        if (! $business->servesZone($home['municipality'] ?? null)) {
            throw ValidationException::withMessages(['home_municipality' => 'O negócio não atende ao domicílio neste município.']);
        }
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
