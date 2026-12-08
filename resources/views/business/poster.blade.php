@php($url = url($business->slug))
<!DOCTYPE html>
<html lang="pt">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Cartaz · {{ $business->name }}</title>
    @vite(['resources/css/app.css'])
    <style>
        @page { size: A4; margin: 0; }
        @media print { .no-print { display: none !important; } body { background: #fff !important; } .sheet { box-shadow: none !important; margin: 0 !important; } }
        .sheet { width: 210mm; min-height: 297mm; }
        /* No telemóvel, mostra a folha inteira em ponto pequeno (a impressão fica igual). */
        @media screen and (max-width: 840px) { .sheet { zoom: 0.65; } }
        @media screen and (max-width: 560px) { .sheet { zoom: 0.45; } }
    </style>
</head>
<body class="bg-zinc-200 font-sans text-zinc-900 antialiased">
    <div class="no-print sticky top-0 z-10 flex items-center justify-center gap-3 bg-zinc-900 px-4 py-3 text-sm text-white">
        <span>Imprima ou guarde em PDF e cole no balcão ou no espelho.</span>
        <button type="button" onclick="window.print()" class="rounded-lg bg-brand-500 px-4 py-1.5 font-semibold text-white hover:bg-brand-600">Imprimir</button>
    </div>

    <main class="sheet mx-auto my-8 flex flex-col items-center bg-white px-[18mm] py-[20mm] text-center shadow-xl">
        <p class="text-lg font-semibold uppercase tracking-[0.2em] text-brand-700">{{ $business->categoryLabel() ?: 'Marcações online' }}</p>
        <h1 class="mt-3 text-5xl font-black leading-tight">{{ $business->name }}</h1>

        @if ($business->isContactOnly())
            <p class="mt-12 text-4xl font-black leading-tight">Veja o nosso {{ mb_strtolower($business->catalogLabel()) }}<br><span class="text-brand-600">e fale connosco</span></p>
        @else
            <p class="mt-12 text-4xl font-black leading-tight">Marque a sua próxima vez<br><span class="text-brand-600">aqui, em 1 minuto</span></p>
        @endif

        <div class="mt-10 w-[110mm] rounded-3xl border-4 border-zinc-900 p-5 [&_svg]:h-auto [&_svg]:w-full">
            {!! \App\Support\Qr::svg($url, 800) !!}
        </div>

        <p class="mt-6 text-xl text-zinc-600">Aponte a câmara do telemóvel para o código</p>
        <p class="mt-2 text-2xl font-bold">{{ preg_replace('#^https?://#', '', $url) }}</p>

        <ul class="mt-10 flex flex-wrap justify-center gap-x-8 gap-y-2 text-lg font-semibold text-zinc-700">
            @if ($business->isContactOnly())
                <li>✓ Fotos e preços</li>
                <li>✓ Horário e localização</li>
                <li>✓ WhatsApp num toque</li>
            @else
                <li>✓ Só horas livres</li>
                <li>✓ Sem chamadas</li>
                <li>✓ Paga no local</li>
            @endif
        </ul>

        <p class="mt-auto pt-12 text-sm text-zinc-400">{{ $business->isContactOnly() ? 'Encontre-nos no' : 'Marcações por' }} <span class="font-bold text-zinc-500">Agenda<span class="text-brand-600">Já</span></span></p>
    </main>
</body>
</html>
