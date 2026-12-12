<x-layouts.app.sidebar :title="$title ?? null">
    <flux:main>
        @include('components.layouts.app.banners')
        {{ $slot }}
    </flux:main>
</x-layouts.app.sidebar>
