{{-- Partilhado pela página do link privado e pelos cartões da área do cliente (trait ManagesBookingAsCustomer). --}}
@use('App\Enums\BookingStatus')
@use('App\Actions\HandleComplaint')
@use('App\Enums\ComplaintAbout')
{{-- Reclamação privada --}}
@if ($booking->complaint)
    @php($complaint = $booking->complaint)
    <section class="{{ ($embedded ?? false) ? 'rounded-xl border border-zinc-200 dark:border-zinc-700' : 'card' }} mt-4 p-5 animate-fade-up">
        <div class="mb-3 flex items-center justify-between gap-3">
            <h2 class="font-semibold">A sua reclamação</h2>
            <span @class([
                'rounded-full px-2.5 py-0.5 text-xs font-semibold',
                'bg-amber-50 text-amber-700 dark:bg-amber-950/50 dark:text-amber-300' => $complaint->isOpen(),
                'bg-brand-50 text-brand-700 dark:bg-brand-950 dark:text-brand-300' => ! $complaint->isOpen(),
            ])>{{ $complaint->status->label() }}</span>
        </div>
        <p class="text-xs text-zinc-500">Sobre: {{ $complaint->about->label() }} · {{ $complaint->created_at->format('d/m H:i') }}</p>
        <p class="mt-2 whitespace-pre-line text-sm">{{ $complaint->body }}</p>

        @if ($complaint->reply)
            <div class="mt-4 rounded-xl bg-zinc-50 p-4 text-sm dark:bg-zinc-800/50">
                <div class="mb-1 text-xs font-semibold text-zinc-500">Resposta de {{ $business->name }} · {{ $complaint->replied_at->format('d/m H:i') }}</div>
                <p class="whitespace-pre-line">{{ $complaint->reply }}</p>
            </div>
        @else
            <p class="mt-4 text-sm text-zinc-500">O negócio ainda não respondeu.{{ $booking->customer->email ? ' Vai receber a resposta por email.' : '' }}</p>
        @endif
    </section>
@elseif ($this->canComplain())
    <section class="{{ ($embedded ?? false) ? 'rounded-xl border border-zinc-200 dark:border-zinc-700' : 'card' }} mt-4 p-5 animate-fade-up">
        @unless ($complaining)
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h2 class="font-semibold">Algo correu mal?</h2>
                    <p class="text-sm text-zinc-500">Pode fazer uma reclamação privada até {{ HandleComplaint::deadline($booking)->translatedFormat('j \d\e F') }}.</p>
                </div>
                <flux:button size="sm" icon="chat-bubble-left-ellipsis" wire:click="$set('complaining', true)">Fazer reclamação</flux:button>
            </div>
        @else
            <div class="mb-4 flex items-center justify-between">
                <h2 class="font-semibold">Reclamação privada</h2>
                <flux:button size="sm" variant="ghost" icon="x-mark" wire:click="$set('complaining', false)" aria-label="Fechar" />
            </div>
            <form wire:submit="submitComplaint" class="space-y-4">
                <flux:radio.group wire:model="complaintAbout" label="Do que se quer queixar?">
                    <flux:radio value="{{ ComplaintAbout::Service->value }}" label="{{ ComplaintAbout::Service->label() }}" />
                    @if ($booking->staffMember)
                        <flux:radio value="{{ ComplaintAbout::Staff->value }}" label="{{ ComplaintAbout::Staff->label() }} ({{ $booking->staffMember->name }})" />
                        <flux:radio value="{{ ComplaintAbout::Both->value }}" label="{{ ComplaintAbout::Both->label() }}" />
                    @endif
                </flux:radio.group>
                <flux:error name="complaintAbout" />

                <flux:textarea wire:model="complaintBody" label="O que aconteceu?" rows="4" maxlength="{{ HandleComplaint::MAX_LENGTH }}" placeholder="Conte o que correu mal, com o máximo de detalhe possível." />
                <flux:error name="complaintBody" />

                <p class="flex gap-2 text-xs text-zinc-500">
                    <flux:icon.lock-closed variant="micro" class="mt-px shrink-0" />
                    Só o dono de {{ $business->name }} vê esta reclamação. Não é pública e o profissional não a vê.
                </p>

                <flux:error name="complaint" />
                <flux:button type="submit" variant="primary" class="w-full">Enviar reclamação</flux:button>
            </form>
        @endunless
    </section>
@endif
