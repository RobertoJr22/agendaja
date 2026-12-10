@props(['rating' => 0, 'size' => 'size-4'])
{{-- Estrelas de 1 a 5 (a média arredonda à meia estrela mais próxima, mostrada como cheia a partir de .5). --}}
<span {{ $attributes->merge(['class' => 'inline-flex items-center gap-0.5']) }} aria-label="{{ number_format((float) $rating, 1, ',', '') }} de 5 estrelas">
    @foreach (range(1, 5) as $n)
        <flux:icon.star variant="solid" class="{{ $size }} {{ round((float) $rating) >= $n ? 'text-amber-400' : 'text-zinc-300 dark:text-zinc-700' }}" />
    @endforeach
</span>
