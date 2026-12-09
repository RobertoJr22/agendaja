{{-- Menu ou catálogo na página pública (modelos Contacto e Mesa/lugar). --}}
@php
    $items = $business->catalogItems()->active()->get();
    $label = $business->catalogLabel();
@endphp

@if ($items->isNotEmpty())
    <section class="card p-5 sm:p-6 animate-fade-up" aria-label="{{ $label }}">
        <h2 class="mb-4 flex items-center gap-2 text-lg font-bold"><flux:icon.queue-list variant="mini" class="text-brand-600" /> {{ $label }}</h2>
        <ul class="grid gap-3 sm:grid-cols-2">
            @foreach ($items as $item)
                <li class="flex gap-3 rounded-xl border border-zinc-100 p-3 dark:border-zinc-800">
                    @if ($item->photoUrl())
                        <img src="{{ $item->photoUrl() }}" alt="" loading="lazy" class="size-20 shrink-0 rounded-lg object-cover">
                    @endif
                    <div class="min-w-0 flex-1">
                        <div class="flex items-start justify-between gap-2">
                            <span class="font-semibold leading-snug">{{ $item->name }}</span>
                            @if ($item->price !== null)
                                <span class="shrink-0 font-bold text-brand-700 dark:text-brand-300">{{ format_kz($item->price) }}</span>
                            @endif
                        </div>
                        @if ($item->description)
                            <p class="mt-1 line-clamp-3 text-sm text-zinc-500">{{ $item->description }}</p>
                        @endif
                    </div>
                </li>
            @endforeach
        </ul>
    </section>
@endif
