{{-- Partilhado pela página do link privado e pelos cartões da área do cliente (trait ManagesBookingAsCustomer). --}}
@use('App\Actions\HandleReview')
@use('App\Support\Loyalty')
@php($box = ($embedded ?? false) ? 'rounded-xl border border-zinc-200 dark:border-zinc-700' : 'card')

{{-- Avaliação pública --}}
@if ($booking->review)
    @php($review = $booking->review)
    <section class="{{ $box }} mt-4 p-5 animate-fade-up">
        <div class="flex items-center justify-between gap-3">
            <h2 class="font-semibold">A sua avaliação</h2>
            <x-stars :rating="$review->rating" />
        </div>
        @if ($review->comment)
            <p class="mt-2 whitespace-pre-line text-sm">{{ $review->comment }}</p>
        @endif
        @if ($review->reply)
            <div class="mt-3 rounded-xl bg-zinc-50 p-3 text-sm dark:bg-zinc-800/50">
                <div class="mb-1 text-xs font-semibold text-zinc-500">Resposta de {{ $booking->business->name }}</div>
                <p class="whitespace-pre-line">{{ $review->reply }}</p>
            </div>
        @endif
    </section>
@elseif ($this->canReview())
    <section class="{{ $box }} mt-4 p-5 animate-fade-up" x-data="{ hover: 0 }">
        <h2 class="font-semibold">Como correu?</h2>
        <p class="text-sm text-zinc-500">A sua avaliação ajuda outros clientes a escolher e {{ $booking->business->name }} a melhorar.</p>

        <form wire:submit="submitReview" class="mt-4 space-y-4">
            <div class="flex gap-1" role="radiogroup" aria-label="Estrelas">
                @foreach (range(1, 5) as $n)
                    <button type="button" wire:click="$set('reviewRating', {{ $n }})" x-on:mouseenter="hover = {{ $n }}" x-on:mouseleave="hover = 0"
                            role="radio" aria-checked="{{ $reviewRating === $n ? 'true' : 'false' }}" aria-label="{{ $n }} {{ $n === 1 ? 'estrela' : 'estrelas' }}"
                            class="rounded-lg p-1 transition hover:scale-110">
                        <flux:icon.star variant="solid" class="size-8"
                            x-bind:class="(hover || {{ $reviewRating }}) >= {{ $n }} ? 'text-amber-400' : 'text-zinc-300 dark:text-zinc-700'" />
                    </button>
                @endforeach
            </div>
            <flux:error name="rating" />

            @if ($reviewRating > 0)
                <flux:textarea wire:model="reviewComment" rows="3" maxlength="{{ HandleReview::MAX_LENGTH }}"
                    :label="$reviewRating >= 4 ? 'O que gostou mais? (opcional)' : 'O que podia ser melhor? (opcional)'" />
                <flux:error name="reviewComment" />
                <p class="flex gap-2 text-xs text-zinc-500">
                    <flux:icon.eye variant="micro" class="mt-px shrink-0" />
                    A avaliação é pública, com o seu primeiro nome. Para um problema que só o dono deve ver, use a reclamação privada.
                </p>
                <flux:button type="submit" variant="primary" class="w-full">Publicar avaliação</flux:button>
            @endif
        </form>
    </section>
@endif

{{-- Cartão de fidelidade --}}
@if ($card = Loyalty::card($booking->business, $booking->customer))
    <section class="{{ $box }} mt-4 p-5 animate-fade-up">
        <div class="flex items-center justify-between gap-3">
            <h2 class="flex items-center gap-2 font-semibold"><flux:icon.gift variant="mini" class="text-highlight-500" /> Cartão de fidelidade</h2>
            <span class="text-sm font-semibold text-brand-700 dark:text-brand-300">{{ $card['stamps'] }}/{{ $card['every'] }}</span>
        </div>
        <div class="mt-3 flex flex-wrap gap-1.5">
            @foreach (range(1, $card['every']) as $n)
                <span @class([
                    'flex size-8 items-center justify-center rounded-full text-xs font-bold',
                    'bg-brand-600 text-white' => $n <= $card['stamps'],
                    'bg-zinc-100 text-zinc-400 dark:bg-zinc-800' => $n > $card['stamps'],
                ])>{{ $n === $card['every'] ? '🎁' : $n }}</span>
            @endforeach
        </div>
        <p class="mt-3 text-sm {{ $card['ready'] ? 'font-semibold text-highlight-600' : 'text-zinc-500' }}">
            {{ $card['ready'] ? 'Tem direito ao prémio: '.$card['reward'].'. Diga no balcão na próxima visita.' : 'Faltam '.($card['every'] - $card['stamps']).' '.(($card['every'] - $card['stamps']) === 1 ? 'visita' : 'visitas').'. Prémio: '.$card['reward'].'.' }}
        </p>
    </section>
@endif
