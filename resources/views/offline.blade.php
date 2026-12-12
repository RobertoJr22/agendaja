<!DOCTYPE html>
<html lang="pt">
<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <meta name="theme-color" content="#009e89" />
    <title>Sem internet · AgendaJá</title>
    {{-- Tudo aqui dentro: esta página abre sem rede (guardada pelo public/sw.js). --}}
    <style>
        :root { color-scheme: light dark; }
        body { margin: 0; min-height: 100vh; display: flex; align-items: center; justify-content: center; padding: 24px;
            font-family: 'Plus Jakarta Sans Variable', system-ui, sans-serif; background: #f4f4f5; color: #18181b; text-align: center; }
        @media (prefers-color-scheme: dark) { body { background: #09090b; color: #f4f4f5; } .muted { color: #a1a1aa !important; } }
        .card { max-width: 360px; }
        .logo { width: 56px; height: 56px; border-radius: 16px; margin: 0 auto 16px; display: block; }
        h1 { font-size: 22px; margin: 0 0 8px; }
        .muted { color: #71717a; font-size: 15px; line-height: 1.5; margin: 0 0 20px; }
        button, a.btn { display: inline-block; border: 0; border-radius: 12px; padding: 12px 20px; font: inherit; font-weight: 700;
            background: #009e89; color: #fff; text-decoration: none; cursor: pointer; }
        a.link { display: block; margin-top: 14px; color: #009e89; font-weight: 600; text-decoration: none; }
    </style>
</head>
<body>
    <div class="card">
        <img src="/icons/icon-192.png" alt="" class="logo" />
        <h1>Sem internet</h1>
        <p class="muted">Esta página ainda não foi guardada no seu telemóvel. Quando a rede voltar, tente outra vez.</p>
        <button type="button" onclick="location.reload()">Tentar outra vez</button>
        <a href="/conta" class="link">As minhas marcações</a>
        <a href="/explorar" class="link">Explorar</a>
    </div>
    <script>window.addEventListener('online', () => location.reload());</script>
</body>
</html>
