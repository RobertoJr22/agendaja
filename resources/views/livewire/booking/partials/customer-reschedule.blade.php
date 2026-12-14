{{-- Partilhado pela página do link privado e pelos cartões da área do cliente (trait ManagesBookingAsCustomer). --}}
@use('App\Enums\BookingStatus')
{{-- Remarcar --}}
@if ($rescheduling)
    <section class="{{ ($embedded ?? false) ? 'rounded-xl border border-zinc-200 dark:border-zinc-700' : 'card' }} mt-4 p-5 animate-scale-in">
        <div class="mb-4 flex items-center justify-between">
            <h2 class="font-semibold">Escolha o novo horário</h2>
            <flux:button size="sm" variant="ghost" icon="x-mark" wire:click="$set('rescheduling', false)" aria-label="Fechar" />
        </div>

        <div class="-mx-5 mb-4 flex gap-2 overflow-x-auto px-5 pb-2 pt-1">
            @foreach ($this->rescheduleDays as $day)
                <button type="button" wire:key="rd-{{ $day['date'] }}" wire:click="pickDate('{{ $day['date'] }}')" @disabled(! $day['open'])
                    @class([
                        'flex w-14 shrink-0 flex-col items-center rounded-xl border py-2 text-sm transition',
                        'border-brand-600 bg-brand-600 text-white' => $newDate === $day['date'],
                        'border-zinc-200 hover:border-brand-400 dark:border-zinc-700' => $newDate !== $day['date'] && $day['open'],
                        'cursor-not-allowed border-transparent text-zinc-300 dark:text-zinc-700' => ! $day['open'],
                    ])>
                    <span class="text-[11px] uppercase">{{ $day['day']->translatedFormat('D') }}</span>
                    <span class="font-bold">{{ $day['day']->format('j') }}</span>
                </button>
            @endforeach
        </div>

        <div class="grid grid-cols-4 gap-2" wire:loading.class="opacity-50" wire:target="pickDate">
            @forelse ($this->rescheduleTimes as $t)
                <button type="button" wire:key="rt-{{ $newDate }}-{{ $t }}" wire:click="$set('newTime', '{{ $t }}')"
                    @class([
                        'rounded-xl border py-2 text-sm font-semibold tabular-nums transition active:scale-95',
                        'border-brand-600 bg-brand-600 text-white' => $newTime === $t,
                        'border-zinc-200 hover:border-brand-400 dark:border-zinc-700' => $newTime !== $t,
                    ])>{{ $t }}</button>
            @empty
                <p class="col-span-4 py-4 text-center text-sm text-zinc-500">Sem horários livres neste dia.</p>
            @endforelse
        </div>

        <flux:error name="reschedule" class="mt-3" />
        <flux:button variant="primary" class="mt-4 w-full" wire:click="reschedule" :disabled="! $newTime">Confirmar novo horário</flux:button>
    </section>
@endif
