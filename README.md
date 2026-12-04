# AgendaJá

**Marcações online para pequenos negócios em Angola**: barbearias, salões e clínicas.

O cliente abre o link do negócio, escolhe o serviço, o dia e uma hora livre, aceita as regras e recebe um código. O dono vê a agenda do dia, regista a chegada, o atraso, a multa (se houver) e o pagamento feito no local.

![Página inicial](docs/screenshots/landing.png)

## O problema

Num pequeno negócio, as marcações chegam por chamada, WhatsApp e caderno. O resultado:

- o dono interrompe o trabalho para atender o telefone;
- duas pessoas ficam marcadas à mesma hora;
- os clientes faltam sem avisar e a hora fica vazia;
- ninguém sabe ao certo quais são as regras de atraso ou cancelamento.

O AgendaJá resolve isto com um link público, horários calculados automaticamente e regras claras que o cliente aceita antes de marcar.

## Funcionalidades

**Para o cliente** (sem conta):

- Página pública do negócio, em `/{nome-do-negocio}`.
- Marcação em 3 passos: serviços (pode juntar vários), dia e hora, e dados.
- Só aparecem horas realmente livres: respeita a duração, as pausas, as folgas, o intervalo entre clientes, a antecedência mínima e o limite de dias.
- Regras mostradas e aceites antes de confirmar, com a multa já calculada para aquela marcação.
- Link privado da marcação: ver os detalhes, **remarcar** (mantém o mesmo código), **cancelar**, e avisar **"Vou atrasar"** (5/10/15/30 min) ou mandar uma mensagem curta.

**Para o dono:**

- Configuração guiada: negócio, serviços (duração e preço) e horário semanal com pausas e dias bloqueados.
- Agenda do dia e da semana: chegada, atraso, multa sugerida (aplicar ou perdoar), conclusão com pagamento (dinheiro, TPA ou transferência), falta e cancelamento.
- Marcações ao balcão (walk-in), sem email obrigatório.
- Mensagens por marcação, com indicador de mensagens novas.
- Ecrã de clientes: pesquisa, histórico, faltas, bloqueio e desbloqueio.
- Painel com as marcações de hoje e da semana e a faturação prevista.

**Automático:**

- Emails de confirmação, cancelamento, remarcação, mensagens novas e aviso de falta.
- Lembrete na véspera (comando agendado).
- Bloqueio de marcações online à 3.ª falta (o limite é configurável).

As regras de negócio completas estão em **[REGRAS.md](REGRAS.md)**.

## Capturas de ecrã

No telemóvel: a página pública do negócio (esquerda) e a página da marcação, onde o cliente avisa um atraso, remarca ou cancela (direita).

![Marcação no telemóvel](docs/screenshots/mobile.png)

## Tecnologias

- **Laravel 12** (PHP 8.2+)
- **Livewire 4 + Volt**: componentes de ficheiro único, sem API separada
- **Flux UI** e **Tailwind CSS v4**: design próprio (cor da marca, cartões, animações discretas que respeitam `prefers-reduced-motion`); ver [docs/GUIA-VISUAL.md](docs/GUIA-VISUAL.md)
- **MySQL/MariaDB** em desenvolvimento, **SQLite** em memória nos testes
- **PHPUnit**: testes de funcionalidade a cobrir as regras de negócio

## Arquitetura

```
app/
├── Actions/            Regras de negócio, uma ação por caso de uso
│   ├── CreateBooking.php        valida, bloqueia o negócio (lockForUpdate) e cria a marcação
│   ├── CreateWalkInBooking.php  marcação ao balcão
│   ├── ManageBooking.php        chegada, multa, pagamento, falta, cancelamentos
│   ├── RescheduleBooking.php    remarcar mantendo o código
│   └── SendBookingMessage.php   mensagens e "Vou atrasar"
├── Services/
│   └── Availability.php  calcula as horas livres (horário − marcações − bloqueios)
├── Enums/                BookingStatus, PaymentMethod, LateFeeType, Party
├── Notifications/        emails (confirmação, lembrete, falta…)
├── Console/Commands/     bookings:send-reminders
└── Support/Notify.php    envia emails sem nunca deixar uma falha estragar a marcação
resources/views/livewire/  ecrãs Volt (público, dono, definições)
```

Algumas decisões:

- **Sem marcações duplicadas**: a criação e a remarcação correm numa transação que bloqueia a linha do negócio e voltam a verificar a disponibilidade antes de gravar.
- **Preços e durações congelados**: cada marcação guarda o nome, a duração e o preço dos serviços no momento em que foi feita. Mudar um serviço não altera marcações antigas.
- **Cliente identificado pelo telefone** por negócio. `923 111 222`, `+244923111222` e `00244923111222` são a mesma pessoa.
- **Isolamento entre negócios**: tudo o que o dono acede passa pelas relações do seu negócio (`$business->bookings()->findOrFail()`).
- **Link privado do cliente**: um token aleatório de 48 caracteres em vez do ID.
- **Limites de pedidos**: rate limiting nas marcações e nas mensagens públicas.

## Como correr

Requisitos: PHP 8.2+, Composer, Node 18+ e MySQL/MariaDB (ou SQLite).

```bash
git clone <url-do-repositorio> agendaja
cd agendaja
composer install
npm install
cp .env.example .env
php artisan key:generate
```

No `.env`, configure a base de dados e o fuso horário:

```env
APP_LOCALE=pt
APP_TIMEZONE=Africa/Luanda
DB_CONNECTION=mysql
DB_DATABASE=agendaja
DB_USERNAME=root
DB_PASSWORD=
MAIL_MAILER=log   # os emails ficam em storage/logs/laravel.log
```

Crie as tabelas com os dados de demonstração e arranque:

```bash
php artisan migrate --seed
npm run build
php artisan serve
```

- Página inicial: http://localhost:8000
- Negócio de demonstração: http://localhost:8000/demo
- Painel do dono: entrar com **demo@agendaja.test** / **demo1234**

O lembrete da véspera precisa do agendador do Laravel. Em produção, adicione ao cron:

```cron
* * * * * cd /caminho/agendaja && php artisan schedule:run >> /dev/null 2>&1
```

Para enviar emails a sério, configure `MAIL_MAILER=smtp` e os respetivos dados no `.env`.

## Testes

```bash
php artisan test
```

Os testes cobrem a disponibilidade (pausas, bloqueios, intervalos, antecedência), as marcações concorrentes e os limites, a multa por atraso, as faltas e o bloqueio, a remarcação, as mensagens, os emails enviados, o lembrete e o isolamento entre negócios.

## Melhorias futuras

- Vários funcionários por negócio, cada um com a sua agenda.
- Pagamento online (ex.: Multicaixa Express).
- Notificações por SMS ou WhatsApp.
- Envio de emails em fila (queue).
- Serviços em grupo (várias pessoas ao mesmo tempo).

---

Projeto de portfólio desenvolvido com Laravel, Livewire e Tailwind CSS.
