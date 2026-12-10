@php
    $demos = \App\Models\Business::whereIn('slug', ['demo', 'demo-restaurante', 'demo-residencial', 'demo-rentacar', 'demo-farmacia'])->pluck('slug')->all();
    $demo = in_array('demo', $demos, true);

    // Os quatro modelos (docs/PLANO-NEGOCIOS.md), cada um com um exemplo para experimentar.
    $kinds = [
        ['icon' => 'scissors', 'title' => 'Serviços com hora marcada', 'who' => 'Barbearias, salões, clínicas, oficinas, explicações',
            'text' => 'O cliente escolhe o serviço, o profissional e a hora livre.', 'demo' => 'demo'],
        ['icon' => 'cake', 'title' => 'Reservas de mesa e espaço', 'who' => 'Restaurantes, lounges, campos de padel, salas',
            'text' => 'O cliente diz quantas pessoas são e a hora. Você vê as mesas ocupadas.', 'demo' => 'demo-restaurante'],
        ['icon' => 'key', 'title' => 'Quartos, casas e viaturas', 'who' => 'Residenciais, hotéis, apartamentos, rent-a-car, salões de festas',
            'text' => 'Aluga-se por horas, dias ou meses. Nunca duas reservas para o mesmo quarto ou carro.', 'demo' => in_array('demo-rentacar', $demos, true) ? 'demo-rentacar' : 'demo-residencial'],
        ['icon' => 'building-storefront', 'title' => 'Montra com contacto', 'who' => 'Farmácias, lojas, cafés, roulotes',
            'text' => 'Uma página com fotos, horário, menu ou produtos e o botão de WhatsApp.', 'demo' => 'demo-farmacia'],
    ];

    $features = [
        ['icon' => 'link', 'title' => 'Um link só seu', 'text' => 'Partilhe o link do seu negócio no WhatsApp, Instagram ou no balcão. O cliente marca sozinho, sem criar conta.'],
        ['icon' => 'clock', 'title' => 'Sem marcações em duplicado', 'text' => 'O cliente só vê o que está livre: horas, mesas, quartos ou viaturas. Respeita o horário, as folgas e o tempo entre clientes.'],
        ['icon' => 'shield-check', 'title' => 'Regras claras', 'text' => 'Tolerância de atraso, multa opcional e prazo de cancelamento. O cliente vê e aceita tudo antes de confirmar.'],
        ['icon' => 'user-minus', 'title' => 'Menos faltas', 'text' => 'Lembrete na véspera por SMS, WhatsApp ou email. Quem falta muitas vezes deixa de poder marcar online até o dono desbloquear.'],
        ['icon' => 'star', 'title' => 'Avaliações reais', 'text' => 'Só quem foi atendido pode avaliar. As estrelas aparecem na sua página e no Explorar, e ajudam novos clientes a escolher.'],
        ['icon' => 'gift', 'title' => 'Clientes que voltam', 'text' => 'Cartão de fidelidade opcional e um lembrete para voltar a marcar quando chega a altura.'],
        ['icon' => 'chat-bubble-left-right', 'title' => 'Avisos rápidos', 'text' => '"Vou atrasar 10 minutos" com um toque. Dono e cliente trocam mensagens curtas ligadas à marcação.'],
        ['icon' => 'banknotes', 'title' => 'Pagamento no local', 'text' => 'Paga-se em mãos, como sempre. Você aponta dinheiro, TPA ou transferência e recebe um resumo da semana.'],
    ];

    $steps = [
        ['title' => 'Crie o seu negócio', 'text' => 'Nome, fotos, horário e o que oferece: serviços, mesas, quartos ou viaturas. Leva 5 minutos.'],
        ['title' => 'Partilhe o link', 'text' => 'No WhatsApp, no Instagram ou com o cartaz QR no balcão. O cliente marca sozinho e recebe um código.'],
        ['title' => 'Atenda e registe', 'text' => 'Marque a chegada e o pagamento, e acompanhe o dia num só ecrã.'],
    ];

    $problems = [
        ['O telefone não para', 'Atender chamadas e responder mensagens a meio do trabalho atrasa toda a gente.'],
        ['Duas reservas, o mesmo lugar', 'O caderno e o WhatsApp acabam em duas pessoas para a mesma hora, mesa, quarto ou carro.'],
        ['Faltas sem aviso', 'Cada falta é uma hora, uma mesa ou um quarto vazio que podia ter sido de outro cliente.'],
    ];
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="scroll-smooth">
    <head>
        @include('partials.head', ['title' => 'Marcações e reservas online para negócios em Angola'])
        <meta name="description" content="AgendaJá: marcações e reservas online para barbearias, clínicas, restaurantes, residenciais, rent-a-car e lojas em Angola. Sem chamadas, sem reservas em duplicado, menos faltas." />
    </head>
    <body class="min-h-screen bg-white text-zinc-900 antialiased dark:bg-zinc-950 dark:text-zinc-100">
        {{-- Cabeçalho --}}
        <header class="sticky top-0 z-30 border-b border-zinc-200/60 bg-white/80 backdrop-blur dark:border-zinc-800/60 dark:bg-zinc-950/80">
            <div class="mx-auto flex h-16 max-w-6xl items-center gap-4 px-4 sm:px-6">
                <a href="{{ route('home') }}"><x-app-logo /></a>

                <nav class="ml-6 hidden gap-6 text-sm font-medium text-zinc-600 md:flex dark:text-zinc-400">
                    <a href="{{ route('feed') }}" class="transition hover:text-brand-600">Trabalhos</a>
                    <a href="{{ route('explore') }}" class="transition hover:text-brand-600">Explorar</a>
                    <a href="#negocios" class="transition hover:text-brand-600">Para quem é</a>
                    <a href="#funcionalidades" class="transition hover:text-brand-600">Funcionalidades</a>
                    <a href="#como-funciona" class="transition hover:text-brand-600">Como funciona</a>
                    @if ($demo)
                        <a href="{{ url('demo') }}" class="transition hover:text-brand-600">Demonstração</a>
                    @endif
                </nav>

                <div class="ml-auto flex items-center gap-2">
                    @auth
                        <flux:button variant="primary" size="sm" :href="route(auth()->user()->homeRoute())">{{ auth()->user()->isClient() ? 'As minhas marcações' : 'Abrir o painel' }}</flux:button>
                    @else
                        <flux:button variant="ghost" size="sm" :href="route('login')">Entrar</flux:button>
                        <flux:button variant="primary" size="sm" :href="route('register', ['tipo' => 'business'])" class="hidden sm:inline-flex">Criar conta grátis</flux:button>
                    @endauth
                </div>
            </div>
        </header>

        <main>
            {{-- Hero --}}
            <section class="relative overflow-hidden">
                <div class="pointer-events-none absolute inset-x-0 top-0 h-[36rem] bg-gradient-to-b from-brand-50 via-brand-50/40 to-transparent dark:from-brand-950/60 dark:via-brand-950/10"></div>
                <div class="pointer-events-none absolute -right-32 -top-32 size-96 rounded-full bg-brand-200/40 blur-3xl dark:bg-brand-800/20"></div>

                <div class="relative mx-auto grid max-w-6xl items-center gap-14 px-4 pb-24 pt-14 sm:px-6 lg:grid-cols-2 lg:pt-20">
                    <div class="animate-fade-up">
                        <span class="inline-flex items-center gap-2 rounded-full bg-white px-3 py-1 text-xs font-semibold text-brand-700 shadow-sm ring-1 ring-brand-100 dark:bg-zinc-900 dark:text-brand-300 dark:ring-brand-900">
                            <span class="size-1.5 rounded-full bg-brand-500"></span> Feito para negócios em Angola
                        </span>

                        <h1 class="mt-5 text-4xl font-extrabold leading-[1.1] tracking-tight sm:text-5xl">
                            Os seus clientes marcam.<br>
                            <span class="text-brand-600 dark:text-brand-400">Você só atende.</span>
                        </h1>

                        <p class="mt-5 max-w-lg text-lg text-zinc-600 dark:text-zinc-400">
                            Marcações e reservas online para todo o tipo de negócio: da barbearia ao restaurante, da residencial ao rent-a-car. Sem chamadas a meio do trabalho, sem reservas em duplicado e com menos faltas.
                        </p>

                        <div class="mt-5 flex flex-wrap gap-1.5 text-xs font-medium text-zinc-600 dark:text-zinc-400">
                            @foreach (['Barbearias', 'Salões', 'Clínicas', 'Restaurantes', 'Residenciais', 'Rent-a-car', 'Salões de festas', 'Farmácias'] as $tag)
                                <span class="rounded-full bg-white px-2.5 py-1 ring-1 ring-zinc-200 dark:bg-zinc-900 dark:ring-zinc-800">{{ $tag }}</span>
                            @endforeach
                        </div>

                        <div class="mt-8 flex flex-col gap-3 sm:flex-row">
                            <flux:button variant="primary" :href="route('register', ['tipo' => 'business'])" icon-trailing="arrow-right" class="!h-12 !px-6">Começar grátis</flux:button>
                            @if ($demo)
                                <flux:button :href="url('demo')" icon="play" class="!h-12 !px-6">Ver como o cliente marca</flux:button>
                            @endif
                        </div>

                        <p class="mt-4 text-sm text-zinc-500">Sem cartão. Os pagamentos continuam a ser feitos no local.</p>
                        <a href="{{ route('explore') }}" class="mt-6 inline-flex items-center gap-1.5 text-sm font-semibold text-brand-700 hover:underline dark:text-brand-300">
                            <flux:icon.magnifying-glass variant="micro" /> Quer marcar um serviço? Explore os negócios
                        </a>
                    </div>

                    {{-- Ilustração: pré-visualização da página de marcação --}}
                    <div class="relative mx-auto w-full max-w-md animate-scale-in [animation-delay:120ms]" aria-hidden="true">
                        <div class="card p-5">
                            <div class="flex items-center gap-3">
                                <span class="flex size-11 items-center justify-center rounded-xl bg-brand-600 text-lg font-bold text-white">K</span>
                                <div>
                                    <div class="font-bold">Barbearia Kilamba</div>
                                    <div class="text-xs text-zinc-500">Kilamba, Luanda</div>
                                </div>
                            </div>

                            <div class="mt-5 text-xs font-semibold uppercase tracking-wide text-zinc-400">Segunda, 7 de dezembro</div>
                            <div class="mt-2 grid grid-cols-4 gap-2 text-center text-sm font-semibold">
                                @foreach (['08:00', '08:30', '09:00', '09:30', '10:00', '10:30', '11:00', '11:30'] as $i => $time)
                                    <span @class([
                                        'rounded-lg py-2',
                                        'bg-brand-600 text-white shadow-sm' => $i === 2,
                                        'bg-zinc-100 text-zinc-300 line-through dark:bg-zinc-800 dark:text-zinc-600' => in_array($i, [1, 5]),
                                        'bg-brand-50 text-brand-700 dark:bg-brand-950/60 dark:text-brand-300' => ! in_array($i, [1, 2, 5]),
                                    ])>{{ $time }}</span>
                                @endforeach
                            </div>

                            <div class="mt-5 flex items-center justify-between rounded-xl bg-zinc-50 px-4 py-3 text-sm dark:bg-zinc-800/60">
                                <span>Corte + barba · 1h</span>
                                <span class="font-bold text-brand-700 dark:text-brand-300">5.000 Kz</span>
                            </div>
                        </div>

                        <div class="card absolute -bottom-7 -left-3 flex items-center gap-3 px-4 py-3 animate-fade-up [animation-delay:400ms] sm:-left-10">
                            <span class="flex size-9 items-center justify-center rounded-full bg-emerald-100 text-emerald-600 dark:bg-emerald-950 dark:text-emerald-300">
                                <flux:icon.check variant="mini" />
                            </span>
                            <div class="text-sm">
                                <div class="font-semibold">Marcação confirmada</div>
                                <div class="text-xs text-zinc-500">Código AJ-4821</div>
                            </div>
                        </div>

                        <div class="card absolute -right-2 -top-5 hidden items-center gap-2 px-3 py-2 text-xs font-medium animate-fade-up [animation-delay:550ms] sm:flex">
                            <flux:icon.bell-alert variant="micro" class="text-highlight-500" /> Lembrete enviado
                        </div>
                    </div>
                </div>
            </section>

            {{-- Problema --}}
            <section class="border-y border-zinc-100 bg-zinc-50/60 dark:border-zinc-900 dark:bg-zinc-900/40">
                <div class="mx-auto grid max-w-6xl gap-8 px-4 py-14 sm:px-6 md:grid-cols-3">
                    @foreach ($problems as [$title, $text])
                        <div>
                            <div class="flex items-center gap-2 font-bold">
                                <flux:icon.x-circle variant="mini" class="text-red-500" /> {{ $title }}
                            </div>
                            <p class="mt-2 text-sm text-zinc-600 dark:text-zinc-400">{{ $text }}</p>
                        </div>
                    @endforeach
                </div>
            </section>

            {{-- Para quem é: os quatro modelos --}}
            <section id="negocios" class="mx-auto max-w-6xl scroll-mt-20 px-4 pt-20 sm:px-6">
                <div class="max-w-2xl">
                    <h2 class="text-3xl font-extrabold tracking-tight">Feito à medida do seu negócio</h2>
                    <p class="mt-3 text-zinc-600 dark:text-zinc-400">Escolhe a categoria e o AgendaJá adapta-se: marcações, mesas, quartos ou só uma montra.</p>
                </div>

                <div class="mt-10 grid gap-4 sm:grid-cols-2">
                    @foreach ($kinds as $kind)
                        <div class="card card-interactive flex flex-col p-6">
                            <div class="flex items-center gap-3">
                                <span class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-brand-600 text-white">
                                    <flux:icon :name="$kind['icon']" class="size-5" />
                                </span>
                                <div>
                                    <h3 class="font-bold">{{ $kind['title'] }}</h3>
                                    <div class="text-xs text-zinc-500">{{ $kind['who'] }}</div>
                                </div>
                            </div>
                            <p class="mt-3 flex-1 text-sm text-zinc-600 dark:text-zinc-400">{{ $kind['text'] }}</p>
                            @if (in_array($kind['demo'], $demos, true))
                                <a href="{{ url($kind['demo']) }}" class="mt-4 inline-flex items-center gap-1 text-sm font-semibold text-brand-700 hover:underline dark:text-brand-300">
                                    Ver um exemplo <flux:icon.arrow-right variant="micro" />
                                </a>
                            @endif
                        </div>
                    @endforeach
                </div>
            </section>

            {{-- Funcionalidades --}}
            <section id="funcionalidades" class="mx-auto max-w-6xl scroll-mt-20 px-4 py-20 sm:px-6">
                <div class="max-w-2xl">
                    <h2 class="text-3xl font-extrabold tracking-tight">Tudo o que um pequeno negócio precisa</h2>
                    <p class="mt-3 text-zinc-600 dark:text-zinc-400">Simples para o cliente, organizado para o dono.</p>
                </div>

                <div class="mt-10 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($features as $feature)
                        <div class="card card-interactive p-6">
                            <span class="flex size-11 items-center justify-center rounded-xl bg-brand-50 text-brand-600 dark:bg-brand-950 dark:text-brand-300">
                                <flux:icon :name="$feature['icon']" class="size-5" />
                            </span>
                            <h3 class="mt-4 font-bold">{{ $feature['title'] }}</h3>
                            <p class="mt-1.5 text-sm text-zinc-600 dark:text-zinc-400">{{ $feature['text'] }}</p>
                        </div>
                    @endforeach
                </div>
            </section>

            {{-- Como funciona --}}
            <section id="como-funciona" class="scroll-mt-20 bg-zinc-900 text-white">
                <div class="mx-auto max-w-6xl px-4 py-20 sm:px-6">
                    <h2 class="text-3xl font-extrabold tracking-tight">Como funciona</h2>

                    <ol class="mt-10 grid gap-10 md:grid-cols-3 md:gap-8">
                        @foreach ($steps as $i => $step)
                            <li class="relative">
                                <span class="flex size-10 items-center justify-center rounded-full bg-brand-500 font-bold text-brand-950">{{ $i + 1 }}</span>
                                @if (! $loop->last)
                                    <span class="absolute left-14 right-4 top-5 hidden h-px bg-white/15 md:block"></span>
                                @endif
                                <h3 class="mt-4 text-lg font-bold">{{ $step['title'] }}</h3>
                                <p class="mt-1.5 text-sm text-zinc-400">{{ $step['text'] }}</p>
                            </li>
                        @endforeach
                    </ol>
                </div>
            </section>

            {{-- Chamada final --}}
            <section class="mx-auto max-w-6xl px-4 py-20 sm:px-6">
                <div class="relative overflow-hidden rounded-[2rem] bg-brand-600 px-6 py-14 text-center text-white sm:px-12">
                    <div class="pointer-events-none absolute -left-20 -top-20 size-72 rounded-full bg-white/10 blur-2xl"></div>
                    <h2 class="relative text-3xl font-extrabold tracking-tight">Pronto para deixar o caderno?</h2>
                    <p class="relative mx-auto mt-3 max-w-xl text-brand-50">Crie a conta, configure o seu negócio e partilhe o link hoje mesmo.</p>
                    <div class="relative mt-8 flex flex-col justify-center gap-3 sm:flex-row">
                        <a href="{{ route('register', ['tipo' => 'business']) }}" class="inline-flex h-12 items-center justify-center rounded-xl bg-white px-6 font-semibold text-brand-700 shadow-sm transition hover:bg-brand-50">Criar conta grátis</a>
                        @if ($demo)
                            <a href="{{ url('demo') }}" class="inline-flex h-12 items-center justify-center rounded-xl px-6 font-semibold text-white ring-1 ring-white/40 transition hover:bg-white/10">Experimentar a demonstração</a>
                        @endif
                    </div>
                </div>
            </section>
        </main>

        <footer class="border-t border-zinc-100 dark:border-zinc-900">
            <div class="mx-auto flex max-w-6xl flex-col items-center justify-between gap-3 px-4 py-8 text-sm text-zinc-500 sm:flex-row sm:px-6">
                <x-app-logo />
                <nav class="flex items-center gap-4">
                    <a href="{{ route('legal.terms') }}" class="hover:text-brand-600">Termos</a>
                    <a href="{{ route('report') }}" class="hover:text-brand-600">Reportar um problema</a>
                    <a href="{{ route('legal.privacy') }}" class="hover:text-brand-600">Privacidade</a>
                    <span>© {{ date('Y') }} {{ config('agendaja.operator.name') }}</span>
                </nav>
            </div>
        </footer>

        @fluxScripts
    </body>
</html>
