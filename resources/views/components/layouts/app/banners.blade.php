{{-- Avisos no topo do painel do dono (negócio suspenso, aviso da equipa por ler).
     Ficam dentro do <flux:main> e ocupam a largura toda, mesmo no telemóvel. --}}
@php($business = auth()->user()->business)
@php($unreadNotice = $business?->notices()->unread()->first())
@if ($business?->suspended_at || ($unreadNotice && ! request()->routeIs('notices.*')))
    <div class="-mx-6 -mt-6 mb-6 lg:-mx-8 lg:-mt-8">
        @if ($business?->suspended_at)
            <div class="border-b border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800 lg:px-8 dark:border-red-900/60 dark:bg-red-950/40 dark:text-red-200">
                <strong>O seu negócio está suspenso</strong> e não aparece aos clientes{{ $business->suspended_reason ? ': '.$business->suspended_reason : '' }}. <a href="{{ route('report', ['assunto' => 'appeal']) }}" class="font-semibold underline">Pedir revisão</a>
            </div>
        @endif

        @if ($unreadNotice && ! request()->routeIs('notices.*'))
            <a href="{{ route('notices.index') }}" wire:navigate @class([
                'flex items-center gap-2 border-b px-4 py-3 text-sm lg:px-8',
                'border-red-200 bg-red-50 text-red-800 dark:border-red-900/60 dark:bg-red-950/40 dark:text-red-200' => $unreadNotice->level === 'final',
                'border-amber-200 bg-amber-50 text-amber-900 dark:border-amber-900/60 dark:bg-amber-950/40 dark:text-amber-200' => $unreadNotice->level === 'warning',
                'border-blue-200 bg-blue-50 text-blue-900 dark:border-blue-900/60 dark:bg-blue-950/40 dark:text-blue-200' => $unreadNotice->level === 'info',
            ])>
                <flux:icon.megaphone variant="mini" class="shrink-0" />
                <span><strong>{{ $unreadNotice->levelLabel() }} da equipa do AgendaJá.</strong> {{ \Illuminate\Support\Str::limit($unreadNotice->body, 90) }}</span>
                <span class="ml-auto shrink-0 font-semibold underline">Ler</span>
            </a>
        @endif
    </div>
@endif
