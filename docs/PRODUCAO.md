# Pôr o AgendaJá em produção

Este guia descreve como instalar o AgendaJá num servidor Linux (por exemplo Ubuntu 24.04) com Nginx, PHP-FPM e MySQL.

## O que o código já faz

- **Email confirmado:** uma conta nova só entra no painel depois de confirmar o email.
- **Registo limitado:** até 5 contas por hora a partir do mesmo endereço.
- **Emails pela fila:** a página não espera pelo servidor de email. Cada email é tentado até 3 vezes, e só sai depois de a marcação ficar gravada.
- **Demonstração desligada:** com `APP_ENV=production`, o negócio `/demo` (de palavra-passe conhecida) não é criado, a não ser com `AGENDAJA_DEMO=true`.
- **Termos e Privacidade:** as páginas `/termos` e `/privacidade` têm ligações no registo, na marcação e no rodapé.

## O que tem de ser tratado por si

| O quê | Para quê |
|---|---|
| Servidor com PHP 8.4, MySQL 8, Nginx e Node 20 (só para compilar) | Correr a aplicação |
| Domínio e certificado HTTPS (por exemplo, Let's Encrypt) | Endereço público e ligação cifrada |
| Serviço de email SMTP (Brevo, Mailgun, Amazon SES…) com o domínio verificado (SPF e DKIM) | Confirmações, lembretes e recuperação de palavra-passe |
| Cópias de segurança da base de dados | Recuperar dados em caso de falha |
| Mapas: os mosaicos vêm de `tile.openstreetmap.org`, que serve pouco tráfego e exige a atribuição (já incluída). Com muito tráfego, usar um fornecedor de mosaicos (MapTiler, Stadia…) | Mapa da página do negócio e do sítio no mapa |
| Credenciais OAuth do Google (opcional) | Botão "Continuar com Google" |
| Revisão dos Termos e da Política de privacidade por um jurista | Os textos são uma base e devem ser adaptados à entidade responsável |

## 1. Instalar

```bash
git clone https://github.com/RobertoJr22/agendaja.git /var/www/agendaja
cd /var/www/agendaja

composer install --no-dev --optimize-autoloader
npm ci && npm run build

cp .env.production.example .env
php artisan key:generate
# Edite o .env: domínio, base de dados, email (SMTP) e a entidade responsável.

php artisan migrate --force
php artisan storage:link

php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan event:cache

chown -R www-data:www-data storage bootstrap/cache
```

> Não corra `php artisan db:seed` em produção. Com `AGENDAJA_DEMO=false` não cria nada, mas não é necessário.

## 2. Nginx

O site aponta para a pasta `public/`:

```nginx
server {
    listen 443 ssl http2;
    server_name o-seu-dominio.ao;
    root /var/www/agendaja/public;
    index index.php;

    # ssl_certificate e ssl_certificate_key (criados pelo certbot)

    add_header X-Frame-Options "SAMEORIGIN";
    add_header X-Content-Type-Options "nosniff";
    add_header Referrer-Policy "strict-origin-when-cross-origin";

    # Rede fraca e dados caros: comprimir texto (os estilos passam de ~390 KB para ~46 KB).
    gzip on;
    gzip_comp_level 6;
    gzip_min_length 1024;
    gzip_vary on;
    gzip_types text/css application/javascript text/javascript application/json image/svg+xml application/manifest+json;

    # Ficheiros com versão no nome (estilos, scripts, letra) e fotos: o telemóvel guarda-os 1 ano.
    location /build/ {
        expires 1y;
        add_header Cache-Control "public, immutable";
        try_files $uri =404;
    }
    location /storage/ {
        expires 1y;
        add_header Cache-Control "public, max-age=31536000";
        try_files $uri =404;
    }
    location /icons/ {
        expires 30d;
        try_files $uri =404;
    }
    # O service worker tem de ser sempre o mais recente.
    location = /sw.js {
        add_header Cache-Control "no-cache";
        try_files $uri =404;
    }

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ \.php$ {
        fastcgi_pass unix:/run/php/php8.4-fpm.sock;
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
        include fastcgi_params;
    }

    location ~ /\.(?!well-known).* {
        deny all;
    }
}

server {
    listen 80;
    server_name o-seu-dominio.ao;
    return 301 https://$host$request_uri;
}
```

## 3. Fila de emails (sempre ligada)

Os emails só saem com um processo `queue:work` a correr. Com o Supervisor, crie o ficheiro `/etc/supervisor/conf.d/agendaja-worker.conf`:

```ini
[program:agendaja-worker]
command=php /var/www/agendaja/artisan queue:work --sleep=3 --tries=3 --max-time=3600
user=www-data
autostart=true
autorestart=true
stopwaitsecs=3600
stdout_logfile=/var/www/agendaja/storage/logs/worker.log
```

```bash
supervisorctl reread && supervisorctl update && supervisorctl start agendaja-worker
```

Os emails que falham as 3 tentativas ficam em `failed_jobs`. Para os ver e reenviar: `php artisan queue:failed` e `php artisan queue:retry all`.

## 4. Agendador (lembretes)

Os lembretes (véspera e umas horas antes) saem de 10 em 10 minutos, entre as 06:00 e as 21:00. Os pedidos de avaliação saem de hora a hora (09:00–20:00), os lembretes para voltar às 10:00 e o resumo semanal do dono à segunda às 08:00 (`routes/console.php`).

```cron
* * * * * cd /var/www/agendaja && php artisan schedule:run >> /dev/null 2>&1
```

## 4.1 SMS e WhatsApp

O código de entrada dos clientes, as confirmações e os lembretes vão por SMS ou WhatsApp (`config/messaging.php`). Sem isto configurado, **os clientes não conseguem entrar com o telefone**.

1. Crie uma conta na [Twilio](https://www.twilio.com) e confirme que envia SMS para Angola (+244). Em alternativa, pode ligar-se outro fornecedor: basta uma classe que implemente `App\Services\Messaging\Messenger`.
2. No `.env`: `MESSAGING_DRIVER=twilio`, `TWILIO_SID`, `TWILIO_TOKEN` e o remetente (`TWILIO_SMS_FROM`).
3. Para usar WhatsApp: `MESSAGING_CHANNEL=whatsapp` e `TWILIO_WHATSAPP_FROM` com um número WhatsApp Business aprovado. A Meta exige **modelos de mensagem aprovados** para as mensagens que não respondem a uma conversa; registe os textos dos avisos como modelos na Twilio.
4. Os SMS saem sem acentos (`MESSAGING_SMS_PLAIN_TEXT=true`): com acentos cada SMS leva só 70 caracteres e custa o dobro ou o triplo.
5. Cada mensagem tem custo. Para enviar só emails nos avisos, `MESSAGING_NOTIFICATIONS=false` (os códigos de entrada continuam a sair). Para não avisar o dono por SMS, `MESSAGING_NOTIFY_OWNER=false`.

## 4.2 Fotos

As fotos dos negócios ficam em `storage/app/public` (é preciso o `php artisan storage:link` do passo 1). São reduzidas ao enviar (máx. 1600 px, WebP), com uma cópia pequena (`-sm`, 800 px; 192 px nos logótipos) para cartões e miniaturas, e entram nas cópias de segurança: copie também essa pasta.

Fotos enviadas antes desta versão: corra uma vez `php artisan images:small` para criar as cópias pequenas (pode repetir-se sem problema).

## 4.3 Entrar com Google (opcional)

Sem estas chaves o botão "Continuar com Google" simplesmente não aparece.

1. Em [console.cloud.google.com](https://console.cloud.google.com), crie um projeto e configure o **ecrã de consentimento OAuth** (tipo Externo; nome AgendaJá, logótipo, email de suporte, links dos Termos e da Política de privacidade). Os acessos pedidos são só os básicos: `openid`, `email` e `profile`.
2. Em **Credenciais → Criar credenciais → ID do cliente OAuth**, tipo **Aplicação Web**.
   - Origem JavaScript autorizada: `https://<domínio>`
   - URI de redirecionamento autorizado: `https://<domínio>/auth/google/callback`
3. No `.env`: `GOOGLE_CLIENT_ID` e `GOOGLE_CLIENT_SECRET`, e depois `php artisan config:cache`.
4. Publique a aplicação no ecrã de consentimento (enquanto estiver "Em teste", só entram os utilizadores de teste que indicar).

Em desenvolvimento, crie umas credenciais à parte com o redirecionamento `http://localhost:8010/auth/google/callback`.

## 5. Cópias de segurança

Um exemplo simples, com uma cópia diária guardada durante 14 dias:

```cron
30 2 * * * mysqldump --single-transaction -u agendaja -p'<palavra-passe>' agendaja | gzip > /var/backups/agendaja/agendaja-$(date +\%F).sql.gz && find /var/backups/agendaja -name '*.sql.gz' -mtime +14 -delete
```

Guarde também uma cópia **fora do servidor** (outro servidor, ou armazenamento na nuvem) e teste de vez em quando se a reposição funciona.

## 6. Atualizar para uma nova versão

```bash
cd /var/www/agendaja
php artisan down
git pull
composer install --no-dev --optimize-autoloader
npm ci && npm run build
php artisan migrate --force
php artisan optimize
php artisan queue:restart
php artisan up
```

## Lista final antes de abrir

- [ ] `APP_ENV=production`, `APP_DEBUG=false` e `APP_KEY` gerada (com `APP_DEBUG=false` o Livewire serve a versão reduzida dos scripts)
- [ ] Compressão (gzip) ligada: `curl -sI -H 'Accept-Encoding: gzip' https://o-seu-dominio.ao/build/assets/<ficheiro>.css` mostra `Content-Encoding: gzip`
- [ ] HTTPS a funcionar, e `http://` redireciona para `https://`
- [ ] Email de teste recebido: criar uma conta e receber a confirmação
- [ ] `queue:work` ligado no Supervisor e o cron do agendador ativo
- [ ] Backup diário a correr, com uma cópia fora do servidor
- [ ] `/demo` devolve "não encontrado"
- [ ] Termos e Política de privacidade revistos, com a entidade responsável preenchida no `.env`
- [ ] Se usar o Google: entrar com uma conta Google no domínio final
- [ ] Teste com um negócio real durante 1 a 2 semanas
