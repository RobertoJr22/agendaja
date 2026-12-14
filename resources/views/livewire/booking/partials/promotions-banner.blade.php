{{-- Promoções do negócio, na sua página. O desconto entra sozinho no resumo ao marcar. --}}
@php($promos = \App\Support\Promotions::live($business))

@if ($promos->isNotEmpty())
    <div class="mt-6 space-y-2" aria-label="Promoções">
        @foreach ($promos as $promo)
            @php($forMe = $promo->mechanic === 'birthday' && auth()->user()?->isClient() && \App\Support\Promotions::inBirthdayWindow(auth()->user(), now(), $promo->valid_days ?: 7))
            <div wire:key="promo-{{ $promo->id }}" @class([
                'flex gap-3 overflow-hidden rounded-2xl p-3 text-sm animate-fade-in',
                'bg-pink-500/10 ring-1 ring-pink-400/50' => $forMe,
                'bg-brand-50 ring-1 ring-brand-200 dark:bg-brand-950/30 dark:ring-brand-900' => ! $forMe,
            ])>
                @if ($promo->imageUrl())
                    <img src="{{ $promo->imageUrl() }}" alt="" class="size-16 shrink-0 rounded-xl object-cover">
                @else
                    <span class="flex size-12 shrink-0 items-center justify-center rounded-xl bg-white/70 text-brand-600 dark:bg-zinc-900/60 dark:text-brand-300"><flux:icon :name="$promo->icon()" /></span>
                @endif
                <div class="min-w-0">
                    <div class="font-bold">{{ $promo->title() }}</div>
                    @if ($promo->description)<p class="text-zinc-700 dark:text-zinc-300">{{ $promo->description }}</p>@endif
                    <p class="mt-0.5 text-xs text-zinc-500">
                        @if ($forMe)
                            <strong class="text-pink-600 dark:text-pink-300">Parabéns! Vale agora para si.</strong>
                        @else
                            {{ $promo->whenLine() }}{{ $promo->mechanic === 'birthday' && auth()->user()?->isClient() && ! auth()->user()->birthday ? ' · ponha o seu aniversário no perfil' : '' }}
                        @endif
                        {{ $promo->conditions ? ' · '.$promo->conditions : '' }} · {{ $promo->benefit === 'gift' ? 'Fica apontada ao marcar.' : 'O desconto entra sozinho ao marcar.' }}
                    </p>
                </div>
            </div>
        @endforeach
    </div>
@endif
