# AgendaJá

**Marcações online para pequenos negócios em Angola**: barbearias, salões e clínicas.

O cliente abre o link do negócio, escolhe o serviço, o profissional (ou "Qualquer disponível"), o dia e uma hora livre, aceita as regras e recebe um código. O dono vê a agenda do dia por profissional, regista a chegada, o atraso, a multa (se houver) e o pagamento feito no local.

![Página inicial](docs/screenshots/landing.png)

## O problema

Num pequeno negócio, as marcações chegam por chamada, WhatsApp e caderno. O resultado:

- o dono interrompe o trabalho para atender o telefone;
- duas pessoas ficam marcadas à mesma hora com o mesmo barbeiro, enquanto outro está parado;
- os clientes faltam sem avisar e a hora fica vazia;
- ninguém sabe ao certo quais são as regras de atraso ou cancelamento.

O AgendaJá resolve isto com um link público, horários calculados automaticamente e regras claras que o cliente aceita antes de marcar.

## Funcionalidades

**Para o cliente** (conta Cliente):

- **Explorar** (`/explorar`): pesquisa por negócio, serviço, prato ou bairro, filtros por grupo (Comer e beber, Dormir, Saúde…) e categoria, município, preço, "Aberto agora", "Reserva online" e "Ao domicílio", e cartões com o preço mínimo e a próxima vaga.
- **Negócios "Só contacto"** (farmácias, cafés, lojas…): página com fotos, horário, menu ou catálogo e botões **WhatsApp** e **Ligar**, sem reserva.
- **No estabelecimento ou ao domicílio**: escolhe onde quer ser atendido; ao domicílio indica a morada (ou uma guardada na conta) e vê a taxa de deslocação no total.
- Página pública do negócio, em `/{nome-do-negocio}`: serviços, onde fica (mapa do OpenStreetMap e "Abrir no Google Maps"), horário e equipa.
- Marcação em 3 passos: serviços (pode juntar vários), profissional, dia e hora, e dados.
- Escolhe **com quem** quer ser atendido, ou "Qualquer disponível": o sistema atribui o profissional menos ocupado nesse dia.
- Só aparecem horas realmente livres: respeita a duração, os serviços que cada profissional faz, as pausas, as folgas, o intervalo entre clientes, a antecedência mínima e o limite de dias.
- Regras mostradas e aceites antes de confirmar, com a multa já calculada para aquela marcação.
- **Conta criada dentro da marcação, só com o telefone**: no último passo recebe um código por SMS ou WhatsApp e fica com conta, sem email nem palavra-passe. Quem preferir cria conta com email ou entra na que já tem.
- **Continuar com Google** na entrada, no registo e na marcação (opcional: aparece com `GOOGLE_CLIENT_ID` e `GOOGLE_CLIENT_SECRET`).
- Página do negócio com **capa, logótipo e galeria de fotos** (toque abre em grande) e botão **Partilhar**.
- **Área do cliente** em `/conta`: próximas marcações e histórico em cartões que esticam para gerir ali mesmo, favoritos (negócios e serviços), perfil e "Marcar de novo".
- Marcações antigas passam para a conta quando o telefone ou o email é confirmado, ou com o código e o telefone da marcação.
- Link privado da marcação (continua nos emails): ver os detalhes, **remarcar** (mantém o mesmo código), **cancelar**, e avisar **"Vou atrasar"** (5/10/15/30 min) ou mandar uma mensagem curta.
- **Reclamação privada** até 7 dias depois de uma marcação concluída, sobre o serviço e/ou o profissional. Só o dono a vê.
- **Avaliações públicas** (1 a 5 estrelas): só quem foi atendido, uma por marcação, até 30 dias depois. Aparecem na página do negócio e no Explorar; o dono responde em «Avaliações».
- **Cartão de fidelidade** (opcional): a cada N visitas, um prémio. O cliente vê o cartão na marcação; o dono marca «Prémio oferecido» em Clientes.
- **Feed «Trabalhos»** (`/trabalhos`): os negócios publicam fotos do que fazem (até 5 por publicação), ligadas a um serviço, prato ou tipo e a quem fez. Separadores «Perto de si» e «A seguir», filtros por tipo e município, «Quero este» abre a marcação com o serviço e o profissional escolhidos. Ver é livre; guardar («As minhas ideias»), seguir e denunciar pedem conta. Com 3 denúncias a publicação fica escondida. O número de guardados só aparece a partir de 5.
- **Novidades de 24 h** (painel «Novidades», `/novidades`): o dono publica uma vaga de última hora (hoje ou amanhã, com desconto opcional de 10–50%) ou uma novidade curta com foto. Aparecem em círculos no topo do feed e na página do negócio; quem segue recebe um email das vagas. A vaga abre a marcação já escolhida, o desconto só vale para aquela hora e só uma pessoa a usa. Se uma marcação das próximas 24 h for cancelada, a vaga publica-se sozinha (pode desligar-se). Máximo 5 ativas.
- **Fila virtual ao vivo** (painel «Fila», `/fila`, negócios com serviços): o dono abre a fila; o cliente (com conta) entra pela página do negócio, recebe uma senha do dia (`/fila/{token}`) que se atualiza sozinha, com quantos estão à frente e os minutos de espera (duração dos serviços à frente a dividir pelos profissionais). Avisos por email/SMS quando faltam 2 pessoas e quando é chamado. O dono chama o próximo, marca «Atendido» ou «Não apareceu» e junta quem chega sem telemóvel. Máximo 40 à espera.
- **Marcar em grupo**: no passo «Data e hora», «Quantas pessoas?» (até 4, nunca mais do que os profissionais que fazem os serviços). Cada pessoa fica com a sua marcação e um profissional diferente, à mesma hora; só aparecem as horas com profissionais livres para todos. Os nomes dos acompanhantes são opcionais. O grupo conta como uma marcação para o limite por telefone e cancelar a marcação principal cancela o grupo. Só no local (não ao domicílio).
- **Notas de voz** nas mensagens da marcação: o cliente e o dono gravam até 60 s no browser (botão do microfone). O ficheiro fica privado (`storage/app/private/voice`) e só se ouve pelo link assinado da página; o email/SMS diz «🎤 Nota de voz».
- **Selos** (`App\Support\Badges`, cache de 1 h): «Nº 1/2/3 em <município>» (os 3 mais bem avaliados do mesmo tipo, mín. 5 avaliações e média 4,5), «Responde rápido» (resposta mediana < 1 h), «Muito procurado» (20 marcações em 30 dias), «Clientes voltam» (40% voltam, mín. 10 clientes) e «Novo» (30 dias). Aparecem na página do negócio, no Explorar e nos Trabalhos; o painel do dono mostra como ganhar os que faltam.
- **Início:** quem tem sessão vai de `/` para o feed «Trabalhos»; a página de apresentação é só para visitantes.
- **Painel de administração** (`/admin`, só para contas com `is_admin`; dar acesso: `php artisan app:admin email@exemplo.ao`, tirar com `--remove`). Resumo (contas, negócios, marcações, faturado, faltas, avaliações, envolvimento, gráfico de 14 dias), Negócios (procurar, suspender com motivo que o dono vê, reativar), Utilizadores (procurar, bloquear: a conta sai e não volta a entrar), Moderação (publicações denunciadas: manter ou apagar; avaliações ofensivas; terminar novidades), Marcações e reclamações (só consulta, para apoio) e Registo (tudo o que os administradores fazem). Para quem não é administrador, `/admin` dá 404.
- **Reportar um problema** (`/reportar`, para todos, com ou sem conta): a pessoa escolhe o assunto (marcação, negócio que não cumpriu, burla, preço, conteúdo impróprio, perigo/assédio, conta, privacidade, erro no app, sugestão; os negócios têm também cliente abusivo, avaliação injusta e pedir revisão de suspensão), descreve e pode juntar uma imagem (guardada em privado). Links no rodapé, nos menus, na página do negócio e na marcação (já com o código). Não há conversa: a equipa trata em `/admin/reportes` (Em análise, Resolvido, Arquivar; perigo e burla aparecem primeiro) e quem reportou vê só o estado. Máximo 5 reportes por hora.
- **Avisos da equipa do AgendaJá** (só num sentido): em Reportes («Avisar o negócio») ou em Negócios («Avisar»), o admin escolhe Informação, Advertência ou Último aviso antes de suspensão e escreve a mensagem. O dono recebe email/SMS, vê uma faixa no painel e a página «Avisos do AgendaJá» (`/avisos`), onde carrega em «Li e compreendi»; não pode responder (se não concordar, usa Reportar um problema). Quem reportou não é revelado. A lista de negócios mostra quantos avisos teve cada um e quantos estão por ler.
- **«Avisa-me se abrir vaga»:** num dia cheio, o cliente pede aviso (qualquer hora, manhã, tarde ou noite, só nas partes do dia em que o negócio está aberto e não há horas livres). Se uma marcação for cancelada ou remarcada, quem está à espera recebe um aviso no telemóvel e por email, com o link já no dia; quem marcar primeiro fica com a vaga (`app/Models/WaitlistEntry.php`, `app/Jobs/NotifyWaitlist.php`).
- **Sinal para confirmar:** o dono pede uma parte do valor ao marcar (percentagem ou valor fixo); o cliente paga por transferência ou Multicaixa Express para a conta do negócio e envia o comprovativo; o dono confirma. Sem comprovativo no prazo, a marcação é cancelada e a vaga fica livre. Cancelar dentro do prazo devolve o sinal; faltar perde-o (`app/Actions/HandleDeposit.php`, `php artisan bookings:expire-deposits`).
- **Leve para rede fraca e dados caros:** fotos em WebP com uma cópia pequena para cartões e miniaturas (a grande só ao abrir; `php artisan images:small` cria-as para fotos antigas), letra servida pelo próprio site num só ficheiro, mapa só carregado quando aparece no ecrã (com «Poupança de dados» ligada, só ao tocar em «Mostrar o mapa»). O telemóvel guarda estilos, scripts, letra e as últimas fotos, e uma cópia do Explorar, Trabalhos, páginas de negócio, termos e das marcações do cliente: sem rede mostra a última cópia (com aviso) ou a página «Sem internet». As cópias de páginas apagam-se ao sair da conta. Em produção: compressão gzip e cache longa no Nginx (ver docs/PRODUCAO.md).
- **Funil da marcação** (`/admin/funil`): quantas visitas chegam a cada passo (abriu, escolheu o serviço/datas, escolheu a hora/quarto, carregou em Confirmar, marcação feita), onde mais desistem, o código por SMS (pedidos e certos) e os negócios com mais visitas e quantas marcaram. Filtros por período e tipo de negócio. Sem dados pessoais: cada visita é um código ao acaso na sessão (sem conta, telefone nem IP); donos e administradores não contam. Guarda-se 180 dias (`model:prune` diário).
- **Notificações no app** (sininho 🔔 para clientes, donos e admin; página `/notificacoes`). Tudo o que acontece vai para o sininho: marcações (confirmar, lembretes, alterar, cancelar, profissional, quarto, prolongar, extra), mensagens e notas de voz, fila, reclamações e respostas, faltas, avaliações e respostas, seguidores, guardados (5, 10, 25…), trabalhos novos de quem segue (1 por dia), vagas e novidades, cartão de fidelidade (falta 1 / prémio), resumo semanal, avisos e moderação da equipa, estado dos reportes; para os administradores: negócios novos, reportes graves e publicações escondidas. **Push no telemóvel** (Web Push, grátis): a pessoa liga em Notificações; o app pode ser instalado no ecrã principal (`manifest.webmanifest`, `sw.js`; no iPhone só depois de «Adicionar ao ecrã principal»). Cada pessoa escolhe o que toca no telemóvel (as essenciais não se desligam). **SMS/WhatsApp só para o essencial**: quem recebe push deixa de receber SMS, menos confirmação, lembretes, cancelamento e alteração. Em produção: gerar as chaves com `php artisan webpush:vapid` (VAPID_PUBLIC_KEY / VAPID_PRIVATE_KEY no .env) e ter a fila a correr.

**Para o dono:**

- Configuração guiada: negócio (com categoria e localização), serviços (duração e preço) e horário semanal com pausas e dias bloqueados.
- **Serviços ao domicílio**: em cada serviço escolhe onde o faz (no local, ao domicílio ou nos dois), e define as zonas que atende, a taxa e o tempo de deslocação. A agenda bloqueia a ida e a volta do profissional.
- **Categoria e localização** para aparecer no Explorar: categoria da lista, por grupos (ou "Outro", escrita pelo dono), município, bairro, morada, ponto de referência e o sítio no mapa.
- **Modelo do negócio**, conforme a categoria: "Serviço" (marcações), "Reserva de mesa" (zonas e mesas), "Reserva de quartos" (tipos, unidades, datas bloqueadas e calendário de ocupação; também viaturas e salões) ou "Só contacto", com **menu ou catálogo** (artigos com preço e foto, por ordem) e WhatsApp.
- **Equipa**: profissionais com cor, serviços que fazem, horário próprio e folgas. Cada profissional tem a sua agenda, por isso o negócio atende vários clientes à mesma hora.
- Agenda do dia e da semana, filtrável por profissional:
  - chegada, atraso e multa sugerida (aplicar ou perdoar);
  - conclusão com pagamento (dinheiro, TPA ou transferência);
  - falta e cancelamento;
  - **troca de profissional**, com aviso ao cliente.
- Marcações ao balcão (walk-in), com escolha do profissional e sem email obrigatório.
- Mensagens por marcação, com indicador de mensagens novas.
- Ecrã de clientes: pesquisa, histórico, faltas, bloqueio e desbloqueio.
- **Reclamações**: lista privada com filtro por estado e profissional, resposta por email ao cliente, e estado aberta/resolvida. A contagem aparece no menu e em cada profissional.
- Painel com as marcações de hoje e da semana e a faturação prevista.
- **Partilhar o link**: copiar, enviar por WhatsApp, descarregar o **QR code** e imprimir um **cartaz** para o balcão.
- **Fotos**: logótipo, capa e galeria até 12 fotos, reduzidas ao enviar para abrirem rápido com dados móveis.

**Automático:**

- Avisos por **email e por SMS ou WhatsApp** (Twilio; em desenvolvimento ficam no log): confirmação, cancelamento, remarcação, troca de profissional, mensagens novas, aviso de falta e reclamações, enviados pela fila.
- Lembretes na véspera e **umas horas antes** (comando agendado).
- «Como correu?» umas horas depois do atendimento, **lembrete para voltar** X dias depois da última visita (se o dono ligar) e **resumo da semana** para o dono à segunda (`bookings:send-follow-ups`).
- No Explorar, os negócios com fotos aparecem primeiro.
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
│   └── Availability.php  horas livres por profissional (horário ∩ horário próprio − marcações − folgas)
├── Enums/                BookingStatus, PaymentMethod, LateFeeType, Party
├── Notifications/        emails (confirmação, lembrete, falta…)
├── Console/Commands/     bookings:send-reminders
└── Support/Notify.php    envia emails sem nunca deixar uma falha estragar a marcação
resources/views/livewire/  ecrãs Volt (público, dono, definições)
```

Algumas decisões:

- **Sem marcações duplicadas**: a criação e a remarcação correm numa transação que bloqueia a linha do negócio e voltam a verificar a disponibilidade antes de gravar.
- **Uma agenda por profissional**: a disponibilidade é calculada para cada profissional. "Qualquer disponível" junta as horas de todos, e na confirmação escolhe o profissional livre com menos minutos marcados nesse dia.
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

Os emails vão para uma fila. Em desenvolvimento, `composer dev` já arranca o servidor, a fila e o Vite. Se usar só `php artisan serve`, corra também `php artisan queue:work`. Por defeito (`MAIL_MAILER=log` e `MESSAGING_DRIVER=log`), os emails, os SMS e os **códigos de entrada** ficam escritos em `storage/logs/laravel.log`. As fotos precisam de `php artisan storage:link`.

### Produção

O guia completo está em **[docs/PRODUCAO.md](docs/PRODUCAO.md)**: servidor, HTTPS, email, fila, agendador, cópias de segurança e uma lista final antes de abrir. O ficheiro [.env.production.example](.env.production.example) tem a configuração base.

Em produção:
- a confirmação do email é obrigatória;
- o negócio de demonstração não é criado;
- os emails saem pela fila, com até 3 tentativas;
- há páginas de [Termos](resources/views/legal/terms.blade.php) e de [Privacidade](resources/views/legal/privacy.blade.php), que devem ser revistas por um jurista antes de abrir.

## Testes

```bash
php artisan test
```

Os testes cobrem:
- a disponibilidade: pausas, bloqueios, intervalos e antecedência;
- a equipa: agenda por profissional, escolha e atribuição automática, horário próprio, folgas, troca de profissional;
- as marcações concorrentes e os limites;
- a multa por atraso, as faltas e o bloqueio;
- a remarcação, as mensagens, os emails enviados e o lembrete;
- as reclamações: prazo de 7 dias, uma por marcação, privacidade entre negócios e resposta do dono;
- o isolamento entre negócios.

## Melhorias futuras

**Todo o tipo de negócios** ([docs/PLANO-NEGOCIOS.md](docs/PLANO-NEGOCIOS.md)): o app passa a servir todos os negócios de uma zona (onde comer, dormir, saúde, carro, compras…), com 4 modelos de gestão e reserva:
- **Serviço** (já existe): serviço + hora;
- **Contacto** (Fase A, feita): página, menu ou catálogo e WhatsApp, sem reserva;
- **Mesa/lugar** (Fase B, feita): nº de pessoas + hora, com zonas (ex.: Sala VIP) e mesas, para restaurantes, bares e campos;
- **Quarto** (Fases C e D): residenciais, hotéis, apartamentos, salões e rent-a-car. Aluga-se por horas, dias (noites) ou meses; paga-se no início, com Prolongar e extra na devolução.

Equipa e rede profissional ([docs/PLANO-EQUIPA.md](docs/PLANO-EQUIPA.md)):
- **Fase 2** (feita): conta Cliente com área própria, zona Explorar com pesquisa e mapa, e serviços no local ou ao domicílio.
- **Fase 3**: profissionais com conta (por convite) e regra do tempo entre negócios.
- **Fase 4**: vagas, perfis de profissionais, feed e conversas entre negócios e profissionais.

Outras melhorias:
- Pagamento online (ex.: Multicaixa Express).
- Serviços em grupo (várias pessoas ao mesmo tempo).

---

Projeto de portfólio desenvolvido com Laravel, Livewire e Tailwind CSS.
