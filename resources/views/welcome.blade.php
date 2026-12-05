@php
    $demo = \App\Models\Business::where('slug', 'demo')->exists();

    $features = [
        ['icon' => 'link', 'title' => 'Um link só seu', 'text' => 'Partilhe o link do seu negócio no WhatsApp, Instagram ou no balcão. O cliente marca sozinho, sem criar conta.'],
        ['icon' => 'clock', 'title' => 'Horários sem conflitos', 'text' => 'Cada serviço tem a sua duração. O sistema só mostra horas livres, respeita pausas, folgas e o intervalo entre clientes.'],
        ['icon' => 'shield-check', 'title' => 'Regras claras', 'text' => 'Tolerância de atraso, multa opcional e prazo de cancelamento. O cliente vê e aceita tudo antes de confirmar.'],
        ['icon' => 'user-minus', 'title' => 'Menos faltas', 'text' => 'Lembrete por email na véspera. Quem falta muitas vezes deixa de poder marcar online até o dono desbloquear.'],
        ['icon' => 'chat-bubble-left-right', 'title' => 'Avisos rápidos', 'text' => '"Vou atrasar 10 minutos" com um toque. Dono e cliente trocam mensagens curtas ligadas à marcação.'],
        ['icon' => 'banknotes', 'title' => 'Pagamento no local', 'text' => 'Paga-se em mãos depois do atendimento. O dono regista dinheiro, TPA ou transferência e vê o que faturou.'],
    ];

    $steps = [
        ['title' => 'Crie o seu negócio', 'text' => 'Nome, link, serviços com preço e duração, e o horário da semana. Leva 5 minutos.'],
        ['title' => 'Partilhe o link', 'text' => 'O cliente escolhe o serviço, o dia e a hora livre, aceita as regras e recebe um código.'],
        ['title' => 'Atenda e registe', 'text' => 'Marque a chegada, conclua com o pagamento e acompanhe o dia num só ecrã.'],
    ];

    $problems = [
        ['O telefone não para', 'Atender chamadas e responder mensagens a meio de um corte atrasa toda a gente.'],
        ['Dois clientes, a mesma hora', 'Marcações no caderno e no WhatsApp acabam em conflitos e clientes à espera.'],
        ['Faltas sem aviso', 'Cada falta é uma hora vazia que podia ter sido de outro cliente.'],
    ];
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="scroll-smooth">
    <head>
        @include('partials.head', ['title' => 'Marcações online para pequenos negócios'])
        <meta name="description" content="AgendaJá: marcações online para barbearias, salões e clínicas em Angola. Sem chamadas, sem conflitos de horário, menos faltas." />
    </head>
    <body class="min-h-screen bg-white text-zinc-900 antialiased dark:bg-zinc-950 dark:text-zinc-100">
        {{-- Cabeçalho --}}
        <header class="sticky top-0 z-30 border-b border-zinc-200/60 bg-white/80 backdrop-blur dark:border-zinc-800/60 dark:bg-zinc-950/80">
            <div class="mx-auto flex h-16 max-w-6xl items-center gap-4 px-4 sm:px-6">
                <a href="{{ route('home') }}"><x-app-logo /></a>

                <nav class="ml-6 hidden gap-6 text-sm font-medium text-zinc-600 md:flex dark:text-zinc-400">
                    <a href="{{ route('explore') }}" class="transition hover:text-brand-600">Explorar</a>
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
                            Marcações online para barbearias, salões e clínicas. Sem chamadas a meio do trabalho, sem duas pessoas à mesma hora e com menos faltas.
                        </p>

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
                    <p class="relative mx-auto mt-3 max-w-xl text-brand-50">Crie a conta, configure os serviços e partilhe o link hoje mesmo.</p>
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
                    <a href="{{ route('legal.privacy') }}" class="hover:text-brand-600">Privacidade</a>
                    <span>© {{ date('Y') }} {{ config('agendaja.operator.name') }}</span>
                </nav>
            </div>
        </footer>

        @fluxScripts
    </body>
</html>
