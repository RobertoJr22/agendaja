{{-- Partilhado pela página do link privado e pelos cartões da área do cliente (trait ManagesBookingAsCustomer). --}}
@use('App\Enums\BookingStatus')
@use('App\Actions\SendBookingMessage')
@use('App\Enums\Party')
{{-- Mensagens --}}
@if ($status === BookingStatus::Confirmed || $this->messages->isNotEmpty())
    <section class="{{ ($embedded ?? false) ? 'rounded-xl border border-zinc-200 dark:border-zinc-700' : 'card' }} mt-4 p-5 animate-fade-up [animation-delay:440ms]">
        <h2 class="mb-1 font-semibold">Mensagens com {{ $business->name }}</h2>
        <p class="mb-4 text-sm text-zinc-500">Para imprevistos. O negócio recebe a mensagem por email.</p>

        @if ($this->messages->isNotEmpty())
            <div class="mb-4 space-y-2">
                @foreach ($this->messages as $msg)
                    <div wire:key="msg-{{ $msg->id }}" @class([
                        'max-w-[85%] rounded-2xl px-3.5 py-2 text-sm animate-fade-in',
                        'ml-auto rounded-br-md bg-brand-600 text-white' => $msg->sender === Party::Customer,
                        'rounded-bl-md bg-zinc-100 dark:bg-zinc-800' => $msg->sender === Party::Owner,
                    ])>
                        @if ($msg->audio_path)
                            <audio controls preload="none" src="{{ $msg->audioUrl() }}" class="h-9 max-w-full"></audio>
                        @else
                            <p>{{ $msg->body }}</p>
                        @endif
                        <p @class(['mt-0.5 text-[11px]', 'text-white/70' => $msg->sender === Party::Customer, 'text-zinc-500' => $msg->sender === Party::Owner])>
                            {{ $msg->sender === Party::Owner ? $business->name.' · ' : '' }}{{ $msg->created_at->format('d/m H:i') }}
                        </p>
                    </div>
                @endforeach
            </div>
        @endif

        @if ($status === BookingStatus::Confirmed)
            <div class="mb-3 flex flex-wrap items-center gap-2">
                <span class="text-sm font-medium text-zinc-600 dark:text-zinc-300">Vou atrasar:</span>
                @foreach (SendBookingMessage::LATE_OPTIONS as $min)
                    <flux:button size="xs" wire:click="sendMessage({{ $min }})" wire:key="late-{{ $min }}">{{ $min }} min</flux:button>
                @endforeach
            </div>
            <form wire:submit="sendMessage" class="flex gap-2">
                <div class="flex-1"><flux:input wire:model="message" placeholder="Escreva uma mensagem…" maxlength="500" /></div>
                <x-voice-recorder method="sendVoice" />
                <flux:button type="submit" variant="primary" icon="paper-airplane" aria-label="Enviar" />
            </form>
            <flux:error name="message" />
            <flux:error name="voice" />
        @endif
    </section>
@endif
