{{-- Partilhado pela página do link privado e pelos cartões da área do cliente (trait ManagesBookingAsCustomer). --}}
@use('App\Enums\BookingStatus')
{{-- Cancelar / remarcar --}}
@if ($status === BookingStatus::Confirmed)
    <div class="mt-6 flex flex-col items-center gap-2">
        @if ($this->canCancel())
            <div class="flex gap-2">
                @unless ($rescheduling || $booking->cannotReschedule())
                    <flux:button size="sm" icon="calendar-days" wire:click="startReschedule">Remarcar</flux:button>
                @endunless
                <flux:button variant="ghost" size="sm" icon="x-mark" wire:click="cancel" wire:confirm="Tem a certeza que quer cancelar esta {{ $booking->word() }}?">
                    Cancelar {{ $booking->word() }}
                </flux:button>
            </div>
        @else
            <p class="text-center text-sm text-zinc-500">Já passou o prazo para cancelar ou remarcar online. Para alterações, contacte o negócio.</p>
        @endif
        <flux:error name="cancel" />
    </div>
@elseif ($status === BookingStatus::Cancelled)
    <div class="mt-6 text-center">
        <flux:button variant="primary" :href="route('booking.public', $business)" icon="calendar-days">Fazer nova {{ $booking->word() }}</flux:button>
    </div>
@endif
