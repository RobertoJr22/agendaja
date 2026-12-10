@php
    $business = auth()->user()->business;
    $activeServices = $business->services()->active()->count();
    $hasHours = $business->workingHours()->exists();
    $todayCount = $business->bookings()->occupying()->whereDate('starts_at', today())->count();
    $weekCount = $business->bookings()->occupying()->whereBetween('starts_at', [now()->startOfWeek(), now()->endOfWeek()])->count();
    $monthExpected = $business->bookings()->occupying()->whereBetween('starts_at', [now()->startOfMonth(), now()->endOfMonth()])->sum('total_price');

    $contact = $business->isContactOnly();
    $tables = $business->usesTables();
    $stays = $business->usesStays();
    $catalog = $business->catalogLabel();
    $spots = $business->spotWord(plural: true);
    $sw = $business->stayWords();

    $steps = $stays ? [
        ['done' => true, 'title' => 'Criar o negócio', 'text' => 'Nome, link e contactos.', 'href' => route('business.settings')],
        ['done' => $business->category && $business->municipality, 'title' => 'Aparecer no Explorar', 'text' => 'Categoria e localização do negócio.', 'href' => route('business.settings').'#localizacao'],
        ['done' => $business->units()->active()->exists(), 'title' => 'Criar os tipos e as '.$sw['units'], 'text' => 'Preço por '.$sw['per'].', fotos, comodidades e quantas tem de cada.', 'href' => route('units.index')],
        ['done' => $business->logo_path || $business->cover_path || $business->photos()->exists(), 'title' => 'Pôr fotos', 'text' => 'Logótipo, capa e fotos. Com fotos, aparece primeiro no Explorar.', 'href' => route('business.settings').'#fotos'],
        ['done' => $business->bookings()->where('is_walk_in', false)->exists(), 'title' => 'Partilhar o link', 'text' => 'Envie aos clientes por WhatsApp ou ponha o QR code na receção.', 'href' => '#partilhar'],
    ] : ($tables ? [
        ['done' => true, 'title' => 'Criar o negócio', 'text' => 'Nome, link e contactos.', 'href' => route('business.settings')],
        ['done' => $business->category && $business->municipality, 'title' => 'Aparecer no Explorar', 'text' => 'Categoria e localização do negócio.', 'href' => route('business.settings').'#localizacao'],
        ['done' => $business->spots()->active()->exists(), 'title' => 'Criar as '.$spots, 'text' => 'Zonas (sala, esplanada, VIP) e '.$spots.' com os lugares de cada uma.', 'href' => route('spots.index')],
        ['done' => $hasHours, 'title' => 'Definir o horário', 'text' => 'Só se reserva dentro do horário.', 'href' => route('schedule.index')],
        ['done' => $business->catalogItems()->active()->exists(), 'title' => 'Juntar o '.mb_strtolower($catalog), 'text' => 'O que serve, com preço e foto.', 'href' => route('catalog.index')],
        ['done' => $business->logo_path || $business->cover_path || $business->photos()->exists(), 'title' => 'Pôr fotos', 'text' => 'Logótipo, capa e fotos. Com fotos, aparece primeiro no Explorar.', 'href' => route('business.settings').'#fotos'],
        ['done' => $business->bookings()->where('is_walk_in', false)->exists(), 'title' => 'Partilhar o link', 'text' => 'Envie aos clientes por WhatsApp ou ponha o QR code na mesa.', 'href' => '#partilhar'],
    ] : ($contact ? [
        ['done' => true, 'title' => 'Criar o negócio', 'text' => 'Nome, link e contactos.', 'href' => route('business.settings')],
        ['done' => $business->category && $business->municipality, 'title' => 'Aparecer no Explorar', 'text' => 'Categoria e localização do negócio.', 'href' => route('business.settings').'#localizacao'],
        ['done' => $business->catalogItems()->active()->exists(), 'title' => 'Juntar o '.mb_strtolower($catalog), 'text' => $catalog === 'Menu' ? 'O que serve, com preço e foto.' : 'O que vende ou faz, com preço e foto.', 'href' => route('catalog.index')],
        ['done' => $business->logo_path || $business->cover_path || $business->photos()->exists(), 'title' => 'Pôr fotos', 'text' => 'Logótipo, capa e fotos. Com fotos, aparece primeiro no Explorar.', 'href' => route('business.settings').'#fotos'],
        ['done' => filled($business->whatsapp), 'title' => 'Indicar o WhatsApp', 'text' => 'Para os clientes lhe escreverem a partir da página.', 'href' => route('business.settings')],
        ['done' => $hasHours, 'title' => 'Definir o horário', 'text' => 'Os clientes veem se está aberto agora.', 'href' => route('schedule.index')],
    ] : [
        ['done' => true, 'title' => 'Criar o negócio', 'text' => 'Nome, link e contactos.', 'href' => route('business.settings')],
        ['done' => $business->category && $business->municipality, 'title' => 'Aparecer no Explorar', 'text' => 'Categoria e localização do negócio.', 'href' => route('business.settings').'#localizacao'],
        ['done' => $activeServices > 0, 'title' => 'Adicionar serviços', 'text' => 'Pelo menos um serviço ativo.', 'href' => route('services.index')],
        ['done' => $hasHours, 'title' => 'Definir horários', 'text' => 'Quando está disponível.', 'href' => route('schedule.index')],
        ['done' => $business->logo_path || $business->cover_path || $business->photos()->exists(), 'title' => 'Pôr fotos', 'text' => 'Logótipo, capa e fotos. Com fotos, aparece primeiro no Explorar.', 'href' => route('business.settings').'#fotos'],
        ['done' => $business->bookings()->where('is_walk_in', false)->exists(), 'title' => 'Partilhar o link', 'text' => 'Envie aos clientes por WhatsApp ou ponha o QR code no balcão.', 'href' => '#partilhar'],
    ]));
    if ($stays) {
        $todayCount = $business->bookings()->occupying()->whereNotNull('stay_from')->whereDate('stay_from', today())->count();
        $todayOut = $business->bookings()->occupying()->whereNotNull('stay_from')->whereDate('ends_at', today())->count();
        $tonight = $business->bookings()->occupying()->whereNotNull('stay_from')->where('stay_from', '<=', today())->where('stay_to', '>', today())->distinct()->count('unit_id');
        $unitCount = $business->units()->active()->count();
    }
    $todayPeople = $tables ? $business->bookings()->occupying()->whereDate('starts_at', today())->sum('party_size') : 0;
    $agendaRoute = $stays ? 'stays.index' : ($tables ? 'reservations.index' : 'bookings.index');
    $unread = \App\Models\BookingMessage::query()
        ->whereHas('booking', fn ($q) => $q->where('business_id', $business->id))
        ->where('sender', \App\Enums\Party::Customer)
        ->whereNull('read_at')
        ->with('booking.customer')
        ->latest()
        ->get();
    $upcoming = $business->bookings()
        ->where('status', \App\Enums\BookingStatus::Confirmed)
        ->where('starts_at', '>=', now()->subMinutes($business->tolerance_minutes))
        ->with(['customer', 'items', 'zone', 'business', 'unitType'])
        ->orderBy('starts_at')
        ->limit(5)
        ->get();

    $completed = collect($steps)->where('done', true)->count();
    $hour = now()->hour;
    $greeting = $hour < 12 ? 'Bom dia' : ($hour < 19 ? 'Boa tarde' : 'Boa noite');
@endphp

<x-layouts.app :title="'Painel'">
    <div class="mx-auto w-full max-w-5xl">
        <x-page-header :title="$greeting.', '.str(auth()->user()->name)->before(' ').'!'" :subtitle="now()->translatedFormat('l, j \d\e F')">
            @if ($contact)
                <flux:button icon="arrow-top-right-on-square" :href="url($business->slug)" target="_blank">Ver a minha página</flux:button>
            @endif
        </x-page-header>

        @unless ($contact)
        <div class="stagger mb-6 grid gap-4 sm:grid-cols-3">
            @foreach ($stays ? [
                ['label' => $sw['unit'] === 'viatura' ? 'Levantamentos hoje' : 'Entradas hoje', 'value' => $todayCount, 'icon' => 'arrow-right-end-on-rectangle'],
                ['label' => $sw['unit'] === 'viatura' ? 'Devoluções hoje' : 'Saídas hoje', 'value' => $todayOut, 'icon' => 'arrow-right-start-on-rectangle'],
                ['label' => $business->chargesPerDay() ? 'Ocupados hoje' : 'Ocupados esta noite', 'value' => $tonight.'/'.$unitCount, 'icon' => 'key'],
            ] : ($tables ? [
                ['label' => 'Reservas hoje', 'value' => $todayCount, 'icon' => 'calendar-days'],
                ['label' => 'Pessoas hoje', 'value' => $todayPeople, 'icon' => 'user-group'],
                ['label' => 'Esta semana', 'value' => $weekCount, 'icon' => 'chart-bar'],
            ] : [
                ['label' => 'Marcações hoje', 'value' => $todayCount, 'icon' => 'calendar-days'],
                ['label' => 'Esta semana', 'value' => $weekCount, 'icon' => 'chart-bar'],
                ['label' => 'Previsto este mês', 'value' => format_kz($monthExpected), 'icon' => 'banknotes'],
            ]) as $stat)
                <div class="card p-5">
                    <div class="flex items-center justify-between">
                        <span class="text-sm font-medium text-zinc-500">{{ $stat['label'] }}</span>
                        <span class="flex size-9 items-center justify-center rounded-lg bg-brand-50 text-brand-600 dark:bg-brand-950 dark:text-brand-300">
                            <flux:icon :name="$stat['icon']" variant="mini" />
                        </span>
                    </div>
                    <div class="mt-3 text-3xl font-extrabold tracking-tight">{{ $stat['value'] }}</div>
                </div>
            @endforeach
        </div>
        @endunless

        @if (! $business->isContactOnly())
            {{-- Selos: o que já ganhou e como ganhar os outros --}}
            <section class="card p-5 sm:p-6 animate-fade-up [animation-delay:150ms]">
                <flux:heading size="lg" class="!font-bold">Os seus selos</flux:heading>
                <flux:text class="mt-1">Aparecem na sua página, no Explorar e nos Trabalhos. Ajudam os clientes a escolher-vos.</flux:text>
                <div class="mt-4 grid gap-2 sm:grid-cols-2">
                    @foreach (\App\Support\Badges::all($business) as $badge)
                        <div wire:key="badge-{{ $badge['key'] }}" @class(['flex gap-3 rounded-xl p-3 text-sm', 'bg-amber-400/10 ring-1 ring-amber-400/40' => $badge['earned'], 'bg-zinc-50 dark:bg-zinc-800/50' => ! $badge['earned']])>
                            <span @class(['flex size-9 shrink-0 items-center justify-center rounded-lg', 'bg-amber-400 text-white' => $badge['earned'], 'bg-zinc-200 text-zinc-400 dark:bg-zinc-700' => ! $badge['earned']])>
                                <flux:icon :name="$badge['icon']" variant="mini" />
                            </span>
                            <div>
                                <div class="font-semibold">{{ $badge['label'] }} @if ($badge['earned'])<span class="text-amber-600">✓</span>@endif</div>
                                <div class="text-zinc-500">{{ $badge['earned'] ? 'Já tem este selo.' : $badge['hint'] }}</div>
                            </div>
                        </div>
                    @endforeach
                </div>
            </section>
        @endif

        @if ($completed < count($steps))
            <section class="card p-5 sm:p-6 animate-fade-up [animation-delay:200ms]">
                <div class="mb-1 flex items-center justify-between gap-4">
                    <flux:heading size="lg" class="!font-bold">Primeiros passos</flux:heading>
                    <span class="text-sm font-semibold text-brand-700 dark:text-brand-300">{{ $completed }}/{{ count($steps) }}</span>
                </div>
                <div class="mb-5 h-1.5 overflow-hidden rounded-full bg-zinc-100 dark:bg-zinc-800">
                    <div class="h-full rounded-full bg-brand-500 transition-all duration-700" style="width: {{ $completed / count($steps) * 100 }}%"></div>
                </div>

                <ol class="space-y-2">
                    @foreach ($steps as $i => $step)
                        <li>
                            <a href="{{ $step['href'] }}" @unless (str_starts_with($step['href'], '#')) wire:navigate @endunless
                               class="group flex items-center gap-4 rounded-xl p-3 transition hover:bg-zinc-50 dark:hover:bg-zinc-800/60">
                                @if ($step['done'])
                                    <span class="flex size-8 shrink-0 items-center justify-center rounded-full bg-brand-600 text-white">
                                        <flux:icon.check variant="mini" />
                                    </span>
                                @else
                                    <span class="flex size-8 shrink-0 items-center justify-center rounded-full border-2 border-zinc-200 text-sm font-bold text-zinc-400 dark:border-zinc-700">{{ $i + 1 }}</span>
                                @endif
                                <span class="min-w-0 flex-1">
                                    <span @class(['block font-semibold', 'text-zinc-400 line-through decoration-zinc-300' => $step['done']])>{{ $step['title'] }}</span>
                                    <span class="block text-sm text-zinc-500">{{ $step['text'] }}</span>
                                </span>
                                <flux:icon.chevron-right variant="mini" class="text-zinc-300 transition group-hover:translate-x-0.5 group-hover:text-zinc-500" />
                            </a>
                        </li>
                    @endforeach
                </ol>
            </section>
        @endif

        <x-share-link :business="$business" class="mt-6 animate-fade-up [animation-delay:220ms]" />

        @if ($contact)
            <section class="card mt-6 flex items-start gap-4 p-5 sm:p-6 animate-fade-up [animation-delay:250ms]">
                <span class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-brand-50 text-brand-600 dark:bg-brand-950 dark:text-brand-300"><flux:icon.chat-bubble-left-right variant="mini" /></span>
                <div class="min-w-0 flex-1">
                    <flux:heading size="lg" class="!font-bold">Só contacto</flux:heading>
                    <flux:text class="mt-1">A sua página mostra as fotos, o horário, o {{ mb_strtolower($catalog) }} e os botões para lhe escreverem no WhatsApp ou ligarem. Pode mudar a forma como os clientes o usam em <a href="{{ route('business.settings') }}#localizacao" class="font-medium text-brand-700 underline dark:text-brand-300" wire:navigate>Negócio</a>.</flux:text>
                </div>
            </section>
        @else
        <div class="mt-6 grid gap-6 lg:grid-cols-5">
            {{-- Próximas marcações --}}
            <section class="card p-5 sm:p-6 lg:col-span-3 animate-fade-up [animation-delay:250ms]">
                <div class="mb-4 flex items-center justify-between gap-4">
                    <flux:heading size="lg" class="!font-bold">{{ $tables || $stays ? 'Próximas reservas' : 'Próximas marcações' }}</flux:heading>
                    <flux:link :href="route($agendaRoute)" wire:navigate class="text-sm">Ver agenda</flux:link>
                </div>

                @forelse ($upcoming as $booking)
                    <a href="{{ route($agendaRoute, ['dia' => $booking->stay_from?->toDateString() ?? $booking->starts_at->toDateString()]) }}" wire:navigate
                       class="-mx-2 flex items-center gap-4 rounded-xl px-2 py-2.5 transition hover:bg-zinc-50 dark:hover:bg-zinc-800/60">
                        <span class="w-14 shrink-0 text-center">
                            <span class="block text-lg font-extrabold leading-none">{{ $booking->starts_at->format('H:i') }}</span>
                            <span class="mt-1 block text-xs text-zinc-500">{{ $booking->starts_at->isToday() ? 'hoje' : ($booking->starts_at->isTomorrow() ? 'amanhã' : $booking->starts_at->translatedFormat('j M')) }}</span>
                        </span>
                        <span class="min-w-0 flex-1">
                            <span class="block truncate font-semibold">{{ $booking->customer->name }}</span>
                            <span class="block truncate text-sm text-zinc-500">@if ($booking->isAtHome())<flux:icon.home variant="micro" class="inline size-3.5" /> @endif{{ $booking->summary() }}</span>
                        </span>
                        @unless ($booking->isReservation())
                            <span class="text-sm font-semibold text-brand-700 dark:text-brand-300">{{ format_kz($booking->total_price) }}</span>
                        @endunless
                    </a>
                @empty
                    <flux:text>Sem marcações por agora. Partilhe o link <span class="font-semibold">/{{ $business->slug }}</span> com os seus clientes.</flux:text>
                @endforelse
            </section>

            {{-- Mensagens por ler --}}
            <section class="card p-5 sm:p-6 lg:col-span-2 animate-fade-up [animation-delay:300ms]">
                <div class="mb-4 flex items-center gap-2">
                    <flux:heading size="lg" class="!font-bold">Mensagens</flux:heading>
                    @if ($unread->isNotEmpty())
                        <span class="rounded-full bg-highlight-500 px-2 py-0.5 text-xs font-bold text-white">{{ $unread->count() }} por ler</span>
                    @endif
                </div>

                @forelse ($unread->take(4) as $message)
                    <a href="{{ route('bookings.index', ['dia' => $message->booking->starts_at->toDateString()]) }}" wire:navigate
                       class="-mx-2 block rounded-xl px-2 py-2.5 transition hover:bg-zinc-50 dark:hover:bg-zinc-800/60">
                        <span class="flex items-center justify-between gap-2 text-sm">
                            <span class="truncate font-semibold">{{ $message->booking->customer->name }}</span>
                            <span class="shrink-0 text-xs text-zinc-500">{{ $message->created_at->diffForHumans() }}</span>
                        </span>
                        <span @class(['mt-0.5 block truncate text-sm', 'font-medium text-highlight-600' => $message->late_minutes, 'text-zinc-500' => ! $message->late_minutes])>{{ $message->body }}</span>
                    </a>
                @empty
                    <flux:text>Nenhuma mensagem nova. Quando um cliente avisar que vai atrasar, aparece aqui.</flux:text>
                @endforelse
            </section>
        </div>
        @endif
    </div>
</x-layouts.app>
