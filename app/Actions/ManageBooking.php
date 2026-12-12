<?php

namespace App\Actions;

use App\Enums\BookingStatus;
use App\Enums\Party;
use App\Enums\PaymentMethod;
use App\Models\Booking;
use App\Models\Business;
use App\Models\Spot;
use App\Models\StaffMember;
use App\Models\Unit;
use App\Notifications\BookingCancelled;
use App\Notifications\BookingStaffChanged;
use App\Notifications\NoShowRecorded;
use App\Services\Availability;
use App\Services\StayAvailability;
use App\Services\TableAvailability;
use App\Support\Alerts;
use App\Support\Notify;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Ações do dono sobre uma marcação (REGRAS.md §8, §9 e §10).
 * Nenhuma ação é automática: o sistema sugere, o dono decide.
 */
class ManageBooking
{
    /** "Cliente chegou": regista a hora, o atraso e a multa sugerida. */
    public function arrive(Booking $booking): Booking
    {
        $this->ensureStatus($booking, BookingStatus::Confirmed, 'Só se pode registar a chegada de marcações confirmadas.');

        if ($booking->arrived_at) {
            throw ValidationException::withMessages(['booking' => 'A chegada já foi registada.']);
        }

        $arrivedAt = now()->second(0);
        $late = max(0, (int) $booking->starts_at->diffInMinutes($arrivedAt, false));

        $booking->update([
            'arrived_at' => $arrivedAt,
            'late_minutes' => $late,
            // Numa reserva de mesa não há valor marcado: não há multa por atraso.
            'late_fee' => $booking->isReservation() || $booking->isStay() ? 0 : $booking->business->lateFeeFor($late, (float) $booking->total_price),
            'late_fee_waived' => false,
        ]);

        return $booking;
    }

    /** Perdoar (ou voltar a aplicar) a multa sugerida. */
    public function setFeeWaived(Booking $booking, bool $waived): Booking
    {
        if ((float) $booking->late_fee <= 0) {
            throw ValidationException::withMessages(['booking' => 'Esta marcação não tem multa.']);
        }

        if ($booking->paid_at) {
            throw ValidationException::withMessages(['booking' => 'O pagamento já foi registado.']);
        }

        $booking->update(['late_fee_waived' => $waived]);

        return $booking;
    }

    /** Concluir o atendimento e registar o pagamento feito no local. */
    public function complete(Booking $booking, PaymentMethod $method, ?float $amount = null): Booking
    {
        $this->ensureStatus($booking, BookingStatus::Confirmed, 'Só se podem concluir marcações confirmadas.');

        if ($amount !== null && $amount < 0) {
            throw ValidationException::withMessages(['amount' => 'O valor não pode ser negativo.']);
        }

        $booking->update([
            'status' => BookingStatus::Completed,
            'arrived_at' => $booking->arrived_at ?? $booking->starts_at,
            'late_minutes' => $booking->late_minutes ?? 0,
            'paid_at' => now(),
            'payment_method' => $method,
            // O valor recebido no local mais o sinal já pago antes.
            'amount_paid' => ($amount ?? $booking->leftToPay()) + $booking->depositPaid(),
        ]);

        Alerts::loyalty($booking->loadMissing(['business', 'customer', 'user']));

        return $booking;
    }

    /** Reserva de mesa terminada: o grupo veio e já saiu (paga o consumo à parte, fora do app). */
    public function finishReservation(Booking $booking): Booking
    {
        $this->ensureStatus($booking, BookingStatus::Confirmed, 'Só se podem concluir reservas confirmadas.');

        $booking->update([
            'status' => BookingStatus::Completed,
            'arrived_at' => $booking->arrived_at ?? $booking->starts_at,
            'late_minutes' => $booking->late_minutes ?? 0,
            // A mesa fica livre a partir de agora (se o grupo saiu mais cedo).
            'occupied_until' => now()->lt($booking->occupied_until) && now()->gt($booking->starts_at) ? now()->second(0) : $booking->occupied_until,
        ]);

        return $booking;
    }

    /**
     * Estadia terminada: o hóspede saiu e pagou. Se saiu antes do previsto,
     * as noites que faltavam ficam livres (o valor recebido é o que o dono indica).
     */
    public function checkOut(Booking $booking, ?PaymentMethod $method = null, float $extra = 0, ?string $extraNote = null): Booking
    {
        $this->ensureStatus($booking, BookingStatus::Confirmed, 'Só se podem concluir reservas confirmadas.');

        if ($extra < 0) {
            throw ValidationException::withMessages(['extra' => 'O valor não pode ser negativo.']);
        }

        $due = $booking->rentDue();

        if (($due > 0 || $extra > 0) && ! $method) {
            throw ValidationException::withMessages(['method' => 'Escolha como pagou.']);
        }

        // O que faltava do aluguer e o extra (atraso, combustível, danos…) ficam apontados.
        if ($due > 0) {
            $this->receive($booking, $method, $due, 'rent');
        }

        if ($extra > 0) {
            $this->receive($booking, $method, $extra, 'extra', $extraNote);
            Alerts::extraCharged($booking->loadMissing(['business', 'user']), $extra, $extraNote);
        }

        $values = [
            'status' => BookingStatus::Completed,
            'arrived_at' => $booking->arrived_at ?? $booking->starts_at,
            'late_minutes' => $booking->late_minutes ?? 0,
        ];

        // Saiu antes do previsto: o resto fica livre (o que já pagou não muda).
        if ($booking->rentPeriod() === 'hour') {
            if (now()->lt($booking->ends_at)) {
                $values += ['ends_at' => now()->second(0), 'occupied_until' => now()->second(0)->addMinutes((int) $booking->business->prep_minutes)];
            }
        } else {
            $leftOn = max(today()->toDateString(), $booking->stay_from->addDay()->toDateString());

            if ($leftOn < $booking->stay_to->toDateString()) {
                $values += ['stay_to' => $leftOn, 'ends_at' => now()->second(0), 'occupied_until' => now()->second(0)];
            }
        }

        $booking->update($values);

        return $booking;
    }

    /**
     * Apontar um pagamento recebido no local (modelo Quarto). O valor total recebido
     * fica também em amount_paid, para os relatórios de sempre.
     */
    public function receive(Booking $booking, PaymentMethod $method, float $amount, string $kind = 'rent', ?string $note = null): Booking
    {
        if (! $booking->isStay() || ! in_array($kind, ['rent', 'extension', 'extra'], true)) {
            abort(404);
        }

        if ($amount <= 0) {
            throw ValidationException::withMessages(['amount' => 'Indique o valor recebido.']);
        }

        $booking->payments()->create(['kind' => $kind, 'amount' => $amount, 'method' => $method, 'note' => $note ? mb_substr($note, 0, 100) : null]);
        $booking->update([
            'paid_at' => now(),
            'payment_method' => $method,
            'amount_paid' => (float) $booking->payments()->sum('amount'),
        ]);
        $booking->unsetRelation('payments');

        return $booking;
    }

    /**
     * Prolongar: mais $qty horas, noites/dias ou meses na mesma unidade, se estiver livre
     * logo a seguir. O preço do período novo junta-se ao total; paga-se por inteiro
     * (apontado aqui se $method vier).
     */
    public function extend(Booking $booking, int $qty, ?PaymentMethod $method = null, float $amount = 0): Booking
    {
        $this->ensureStatus($booking, BookingStatus::Confirmed, 'Só se podem prolongar reservas confirmadas.');

        if (! $booking->isStay() || $qty < 1) {
            throw ValidationException::withMessages(['extQty' => 'Indique quanto quer prolongar.']);
        }

        DB::transaction(function () use ($booking, $qty) {
            $business = Business::query()->lockForUpdate()->findOrFail($booking->business_id);
            $availability = new StayAvailability($business);
            $quote = $availability->extension($booking, $qty);
            $free = $availability->freeUnitsAny($quote, ignoreBookingId: $booking->id);

            if (! $free->contains('id', $booking->unit_id)) {
                throw ValidationException::withMessages(['extQty' => ($booking->unit?->name ?? 'A unidade').' não está livre a seguir. Mude primeiro de unidade ou prolongue menos.']);
            }

            $price = (float) ($booking->unitType?->priceFor($booking->rentPeriod()) ?? 0) * $qty;

            $booking->update([
                'stay_to' => $booking->rentPeriod() === 'hour' ? $booking->stay_to : $quote['to'],
                'ends_at' => $quote['endsAt'],
                'occupied_until' => $quote['occupiedUntil'],
                'nights' => (int) $booking->nights + $qty,
                'total_price' => (float) $booking->total_price + $price,
            ]);
        });

        if ($method && $amount > 0) {
            $this->receive($booking, $method, $amount, 'extension');
        }

        Alerts::stayExtended($booking->loadMissing(['business', 'user']));

        return $booking;
    }

    /** Passar a estadia para outra unidade livre nessas noites (o preço não muda). */
    public function changeUnit(Booking $booking, Unit $unit): Booking
    {
        $this->ensureStatus($booking, BookingStatus::Confirmed, 'Só se pode mudar a unidade de reservas confirmadas.');

        if ($unit->business_id !== $booking->business_id || ! $booking->isStay()) {
            abort(404);
        }

        DB::transaction(function () use ($booking, $unit) {
            $business = Business::query()->lockForUpdate()->findOrFail($booking->business_id);
            $availability = new StayAvailability($business);
            $free = $availability->freeUnitsAny($availability->quoteOf($booking), ignoreBookingId: $booking->id);

            if (! $free->contains('id', $unit->id)) {
                throw ValidationException::withMessages(['unit' => $unit->name.' não está livre nessas datas.']);
            }

            $booking->update(['unit_id' => $unit->id, 'unit_type_id' => $unit->unit_type_id]);
        });

        Alerts::unitChanged($booking->load(['unit', 'unitType', 'business', 'user']));

        return $booking;
    }

    /** Passar a reserva para outra mesa, livre a essa hora (o grupo não é avisado: é a mesma reserva). */
    public function changeSpot(Booking $booking, Spot $spot): Booking
    {
        $this->ensureStatus($booking, BookingStatus::Confirmed, 'Só se pode mudar a mesa de reservas confirmadas.');

        if ($spot->business_id !== $booking->business_id || ! $booking->isReservation()) {
            abort(404);
        }

        DB::transaction(function () use ($booking, $spot) {
            $business = Business::query()->lockForUpdate()->findOrFail($booking->business_id);
            $free = (new TableAvailability($business))->freeSpotsAt($booking->starts_at, ignoreBookingId: $booking->id, end: $booking->occupied_until);

            if (! $free->contains('id', $spot->id)) {
                throw ValidationException::withMessages(['spot' => $spot->name.' não está livre a essa hora.']);
            }

            $booking->update(['spot_id' => $spot->id, 'zone_id' => $spot->zone_id]);
        });

        return $booking->load(['spot', 'zone']);
    }

    /** Pode ser marcada como falta? Só depois de passar a tolerância e se o cliente não chegou. */
    public function canMarkNoShow(Booking $booking): bool
    {
        return $booking->status === BookingStatus::Confirmed
            && ! $booking->arrived_at
            && now()->gt($booking->starts_at->copy()->addMinutes($booking->business->tolerance_minutes));
    }

    /** "Não compareceu": conta a falta e bloqueia o cliente ao atingir o limite. */
    public function markNoShow(Booking $booking): Booking
    {
        if (! $this->canMarkNoShow($booking)) {
            throw ValidationException::withMessages([
                'booking' => 'Só pode marcar falta depois de passar a tolerância, e se o cliente não chegou.',
            ]);
        }

        DB::transaction(function () use ($booking) {
            $booking->update(['status' => BookingStatus::NoShow]);

            $customer = $booking->customer()->lockForUpdate()->first();
            $customer->no_show_count++;

            if ($customer->no_show_count >= $booking->business->no_show_block_threshold) {
                $customer->is_blocked = true;
            }

            $customer->save();
        });

        app(HandleDeposit::class)->afterNoShow($booking);
        Notify::send($booking->customer->fresh(), new NoShowRecorded($booking));

        return $booking;
    }

    /** O cliente ainda pode cancelar/remarcar online? Até ao prazo do negócio (REGRAS.md §7). */
    public function customerCanChange(Booking $booking): bool
    {
        if ($booking->isStay()) {
            // Estadias: até N dias antes da entrada (0 = até ao próprio dia).
            $days = (int) $booking->business->stay_cancel_days;
            $deadline = $days === 0 ? $booking->stay_from->endOfDay() : $booking->stay_from->startOfDay()->subDays($days);

            return $booking->status === BookingStatus::Confirmed && now()->lte($deadline);
        }

        return $booking->status === BookingStatus::Confirmed
            && now()->lte($booking->starts_at->copy()->subMinutes($booking->business->cancel_deadline_minutes));
    }

    /** Cancelamento pelo cliente, pelo link privado. */
    public function cancelByCustomer(Booking $booking): Booking
    {
        if (! $this->customerCanChange($booking)) {
            throw ValidationException::withMessages(['cancel' => 'Já passou o prazo para cancelar online. Por favor contacte o negócio.']);
        }

        $booking->update([
            'status' => BookingStatus::Cancelled,
            'cancelled_by' => Party::Customer,
            'cancelled_at' => now(),
        ]);

        // Dentro do prazo: se já pagou o sinal, o negócio devolve-o.
        app(HandleDeposit::class)->afterCancel($booking);
        Notify::send($booking->business->owner, new BookingCancelled($booking));

        // Quem marcou para o grupo cancela também as marcações dos acompanhantes.
        if (! $booking->guest_name) {
            $booking->groupMates()->where('status', BookingStatus::Confirmed)
                ->each(fn (Booking $mate) => $mate->update(['status' => BookingStatus::Cancelled, 'cancelled_by' => Party::Customer, 'cancelled_at' => now()]));
        }

        app(PublishDeal::class)->fromCancellation($booking);

        return $booking;
    }

    /** Cancelamento pelo dono: o cliente não é penalizado (REGRAS.md §7). */
    public function cancelByOwner(Booking $booking): Booking
    {
        $this->ensureStatus($booking, BookingStatus::Confirmed, 'Só se podem cancelar marcações confirmadas.');

        $booking->update([
            'status' => BookingStatus::Cancelled,
            'cancelled_by' => Party::Owner,
            'cancelled_at' => now(),
        ]);

        app(HandleDeposit::class)->afterCancel($booking);
        Notify::send($booking->customer, new BookingCancelled($booking));
        app(PublishDeal::class)->fromCancellation($booking);

        return $booking;
    }

    /**
     * Passar a marcação para outro funcionário (docs/PLANO-EQUIPA.md, Fase 1).
     * O novo funcionário tem de fazer os serviços e estar livre a essa hora.
     */
    public function changeStaff(Booking $booking, StaffMember $member): Booking
    {
        $this->ensureStatus($booking, BookingStatus::Confirmed, 'Só se pode trocar o profissional de marcações confirmadas.');

        if ($member->business_id !== $booking->business_id) {
            abort(404);
        }

        if ($member->id === $booking->staff_member_id) {
            return $booking;
        }

        $booking->loadMissing('items');
        $serviceIds = $booking->serviceIds();

        if ($member->services()->whereIn('services.id', $serviceIds)->count() !== count($serviceIds)) {
            throw ValidationException::withMessages(['staff' => $member->name.' não faz todos os serviços desta marcação.']);
        }

        DB::transaction(function () use ($booking, $member) {
            $business = Business::query()->lockForUpdate()->findOrFail($booking->business_id);

            if (! (new Availability($business))->staffCanTake($member, $booking->starts_at, $booking->ends_at, $booking->occupied_until, $booking->id, $booking->occupied_from)) {
                throw ValidationException::withMessages(['staff' => $member->name.' não está livre a essa hora.']);
            }

            $booking->update(['staff_member_id' => $member->id]);
        });

        $booking->load(['staffMember', 'customer', 'business']);
        Notify::send($booking->customer, new BookingStaffChanged($booking));

        return $booking;
    }

    private function ensureStatus(Booking $booking, BookingStatus $expected, string $message): void
    {
        if ($booking->status !== $expected) {
            throw ValidationException::withMessages(['booking' => $message]);
        }
    }
}
