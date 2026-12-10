<?php

namespace App\Actions;

use App\Models\Booking;
use App\Models\Business;
use App\Models\Deal;
use App\Models\User;
use App\Notifications\DealPublished;
use App\Services\Availability;
use App\Support\ImageUpload;
use App\Support\Notify;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

/**
 * Novidades de 24 h (docs/PLANO-NEGOCIOS.md, «Clientes que voltam»):
 * - vaga: uma hora livre hoje ou amanhã, com desconto opcional; só uma pessoa a marca;
 * - novidade: texto e foto opcional, dura 24 h;
 * - quando uma marcação das próximas 24 h é cancelada, a vaga publica-se sozinha (se o dono deixar).
 * Quem segue o negócio recebe um email quando sai uma vaga.
 */
class PublishDeal
{
    public function slot(Business $business, int $serviceId, CarbonImmutable $startsAt, ?int $staffId = null, ?int $discount = null, ?string $text = null, bool $auto = false): Deal
    {
        $service = $business->services()->active()->find($serviceId);

        if (! $service) {
            throw ValidationException::withMessages(['dealService' => 'Escolha o serviço.']);
        }

        if ($discount !== null && ! in_array($discount, Deal::DISCOUNTS, true)) {
            throw ValidationException::withMessages(['dealDiscount' => 'Escolha um desconto da lista.']);
        }

        if ($startsAt->lte(now()) || $startsAt->gt(now()->addDays(2)->endOfDay())) {
            throw ValidationException::withMessages(['dealTime' => 'A vaga tem de ser hoje ou amanhã, numa hora que ainda não passou.']);
        }

        $this->ensureRoom($business);

        $staff = CreateBooking::candidateStaff($business, [$service->id], $staffId);

        if ((new Availability($business))->freeStaffAt($startsAt, (int) $service->duration_minutes, $staff)->isEmpty()) {
            throw ValidationException::withMessages(['dealTime' => 'Essa hora já não está livre.']);
        }

        $deal = $business->deals()->create([
            'kind' => 'slot',
            'text' => trim((string) $text) ?: null,
            'service_id' => $service->id,
            'staff_member_id' => $staffId,
            'starts_at' => $startsAt,
            'discount_percent' => $discount,
            'is_auto' => $auto,
            'expires_at' => $startsAt,
        ]);

        $this->notifyFollowers($deal);

        return $deal;
    }

    public function news(Business $business, string $text, ?UploadedFile $photo = null): Deal
    {
        $text = trim($text);

        if ($text === '') {
            throw ValidationException::withMessages(['dealText' => 'Escreva a novidade.']);
        }

        $this->ensureRoom($business);

        return $business->deals()->create([
            'kind' => 'news',
            'text' => mb_substr($text, 0, 140),
            'photo_path' => $photo ? ImageUpload::store($photo, 'deals/'.$business->id, 1200) : null,
            'expires_at' => now()->addDay(),
        ]);
    }

    /** Uma marcação foi cancelada: se era para as próximas 24 h, a vaga vai para quem segue o negócio. */
    public function fromCancellation(Booking $booking): ?Deal
    {
        $business = $booking->business;

        if (! $business->auto_deals || $booking->isStay() || $booking->isReservation() || $booking->isAtHome()
            || $booking->starts_at->lt(now()->addHour()) || $booking->starts_at->gt(now()->addDay())) {
            return null;
        }

        $serviceId = $booking->items()->whereNotNull('service_id')->value('service_id');

        if (! $serviceId || $business->deals()->active()->count() >= Deal::MAX_ACTIVE) {
            return null;
        }

        try {
            return $this->slot($business, (int) $serviceId, CarbonImmutable::instance($booking->starts_at), $booking->staff_member_id, null, 'Vaga libertada', auto: true);
        } catch (ValidationException) {
            return null; // A hora já não está livre (ou o serviço foi desligado).
        }
    }

    /** A vaga pode ser usada nesta marcação? (o mesmo negócio, a mesma hora e o serviço escolhido) */
    public static function appliesTo(?Deal $deal, Business $business, array $serviceIds, CarbonImmutable $startsAt): bool
    {
        return $deal && $deal->isSlot() && $deal->isActive()
            && $deal->business_id === $business->id
            && in_array($deal->service_id, array_map('intval', $serviceIds), true)
            && $deal->starts_at->equalTo($startsAt->second(0));
    }

    private function ensureRoom(Business $business): void
    {
        if ($business->deals()->active()->count() >= Deal::MAX_ACTIVE) {
            throw ValidationException::withMessages(['deal' => 'Já tem '.Deal::MAX_ACTIVE.' novidades ativas. Termine uma para publicar outra.']);
        }
    }

    private function notifyFollowers(Deal $deal): void
    {
        User::query()
            ->whereHas('favorites', fn ($q) => $q->where('business_id', $deal->business_id)->whereNull('service_id'))
            ->whereNotNull('email')
            ->each(fn (User $user) => Notify::send($user, new DealPublished($deal)));
    }
}
