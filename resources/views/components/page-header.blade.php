@props(['title', 'subtitle' => null])

<div class="mb-8 flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between animate-fade-up">
    <div>
        <flux:heading size="xl" level="1" class="!text-2xl !font-extrabold tracking-tight sm:!text-3xl">{{ $title }}</flux:heading>
        @if ($subtitle)
            <flux:text class="mt-1">{{ $subtitle }}</flux:text>
        @endif
    </div>

    @if ($slot->isNotEmpty())
        <div class="flex shrink-0 items-center gap-2">{{ $slot }}</div>
    @endif
</div>
