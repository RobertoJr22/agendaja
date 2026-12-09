# AgendaJá — Regras de Negócio

Sistema de marcações online para pequenos negócios (salões, barbearias, clínicas, oficinas).

## 1. Problema que resolve

| Problema atual | Solução no AgendaJá |
|---|---|
| O dono perde tempo ao telefone/WhatsApp a combinar horários | O cliente marca sozinho, a qualquer hora |
| Duas pessoas marcadas para a mesma hora | O sistema só mostra horários livres |
| Clientes que marcam e não aparecem | Registo de faltas e bloqueio de quem falta muito |
| Marcações em papel ou de memória, sem histórico | Tudo registado: quem veio, quando, quanto pagou |
| O dono não sabe quanto vai faturar | Painel com marcações e valores previstos |

## 2. Atores

- **Dono do negócio**: tem conta (login) e gere serviços, equipa, horários, marcações e mensagens.
- **Profissional (funcionário)**: quem atende. Por agora é um registo criado pelo dono, sem conta própria.
- **Cliente**: para marcar online precisa de uma **conta Cliente**, que pode criar no último passo da marcação. Gere tudo na área do cliente (`/conta`).
  - As marcações **ao balcão** (o cliente aparece pessoalmente ou liga, e o dono regista no painel) continuam sem conta.
  - Uma conta Empresa não pode marcar como cliente.

Há dois tipos de conta: **Empresa** (dono) e **Cliente**. **Cada conta Empresa tem um negócio.** Cada negócio tem **um ou mais profissionais**, e cada profissional tem a sua agenda.
O plano para as contas de profissional e as vagas está em [docs/PLANO-EQUIPA.md](docs/PLANO-EQUIPA.md).

### Encontrar negócios (Explorar)

- O dono indica a **categoria** (lista do AgendaJá ou "Outro", com o texto dele) e a **localização**: município e bairro (obrigatórios), morada, ponto de referência e, opcionalmente, o sítio no mapa.
- As categorias estão em **grupos**: Comer e beber, Dormir, Saúde, Beleza, Carro, Compras, Serviços, Lazer, Educação e Outro.
- Um negócio só aparece no Explorar com **categoria, município e pelo menos um serviço ativo**. Um negócio "Só contacto" não precisa de serviços. Até lá, o painel avisa o dono.
- A pesquisa procura no nome do negócio, nos serviços ativos, nos artigos do menu ou catálogo, no bairro e na categoria, incluindo os outros nomes por que se procura (ex.: "marisqueira" encontra os restaurantes, "canalizador" as reparações em casa). Os filtros são grupo e categoria, município, preço máximo de um serviço, "Aberto agora" (horário semanal, sem dias bloqueados), "Reserva online" e "Ao domicílio".
- Cada cartão mostra o preço mais baixo e a **próxima vaga** do serviço mais curto, nos próximos 7 dias. É só uma pista: a marcação volta a confirmar tudo.
- A página do negócio mostra onde fica (mapa e "Abrir no Google Maps", pelo pino ou pela morada), o horário da semana e a equipa.

### Modelos de negócio

Cada negócio funciona num **modelo**, que a categoria decide ([docs/PLANO-NEGOCIOS.md](docs/PLANO-NEGOCIOS.md)):

- **Serviço**: o cliente marca serviço e hora (barbearias, salões, clínicas…). É tudo o que está neste documento.
- **Só contacto**: sem reservas. O dono mostra fotos, horário, **menu ou catálogo** (até 100 artigos, com nome, descrição, preço e foto, por ordem dele) e o **WhatsApp**. O cliente vê e toca em WhatsApp (abre a conversa com "Olá! Vi o … no AgendaJá.") ou em Ligar. Ex.: farmácia, café, loja.
- **Reserva de mesa** (Mesa/lugar): o cliente escolhe quantas pessoas são, a zona (ou "Qualquer uma"), o dia e a hora. Ex.: restaurante, bar, campo de padel.
  - O dono cria **zonas** (ex.: Sala principal, Esplanada, Sala VIP) com descrição, consumo mínimo por mesa, mínimo de pessoas e "só por telefone", e as **mesas** (ou campos) com quantas pessoas cabem.
  - Define a duração da reserva (ex.: 2 horas), de quanto em quanto tempo se reserva (ex.: às horas e às meias) e o grupo máximo online. Grupos maiores falam com o negócio pelo WhatsApp ou por chamada.
  - Só aparecem as horas em que uma mesa onde o grupo cabe está livre durante toda a reserva, sem passar da hora de fecho. O app dá a **mesa mais pequena onde o grupo cabe**.
  - O interruptor **"Aceitar reservas online"** desliga as reservas sem apagar nada: a página fica como "Só contacto" e as reservas já feitas continuam.
  - Sem preço nem multa por atraso: o cliente paga o que consumir. Tolerância, faltas e bloqueio como nas marcações. Não se remarca: cancela e faz outra.
  - O dono vê as reservas em **Reservas**: Chegou, Já saiu, Não compareceu, Mudar de mesa, Cancelar e **Reserva ao balcão** (pode reservar fora das regras online).
- **Reserva de quartos** (Quarto): o cliente escolhe a entrada, a saída e quantas pessoas. Ex.: hotel, residencial, apartamento, rent-a-car, salão de festas.
  - O dono cria **tipos** (ex.: Quarto duplo, Suite) com fotos, comodidades, pessoas e **preço por noite** (ou por dia), e as **unidades** de cada tipo (Quarto 1, Quarto 2…). Pode **bloquear datas** de uma unidade (obras).
  - Define a hora de entrada e de saída, a estadia mínima e até quantos dias antes o cliente cancela online.
  - O cliente vê só os tipos onde o grupo cabe e com uma unidade livre em **todas** as noites, com o preço total. Quem sai a 13 liberta o quarto para quem entra a 13. Rent-a-car e salões contam por dia (de 10 a 10 é 1 dia).
  - O app dá a primeira unidade livre do tipo. Paga no local. Não se remarca: cancela e faz outra.
  - O dono vê tudo em **Reservas**: entradas, saídas e hospedados de cada dia, o **calendário de ocupação** (14 dias), Chegou, Saiu (com pagamento; se sair antes, as noites que faltam ficam livres), Não compareceu (as noites ficam livres), Mudar de quarto, Cancelar e **Reserva ao balcão**.
  - O interruptor **"Aceitar reservas online"** funciona como nas mesas.
- Algumas categorias deixam escolher (ex.: "Outro": Serviço ou Só contacto; restaurante: Reserva de mesa ou Só contacto; bar: Só contacto ou Reserva de mesa). As outras têm um só modelo.
- Um negócio "Só contacto" não tem Marcações, Serviços, Equipa, Clientes nem Reclamações no painel, nem regras de atraso e faltas.
- O dono pode mudar de modelo nas definições, se não tiver marcações ou reservas confirmadas por fazer.
- O WhatsApp tem de ser um telemóvel angolano. Na criação do negócio, o telefone serve de WhatsApp se o dono o indicar.

## 3. Serviços

- O dono cria quantos serviços quiser, cada um com **nome, duração, preço** e estado (ativo/inativo).
- A **duração é definida pelo dono, por serviço**. O cliente não escolhe a duração.
- Alterar a duração ou o preço de um serviço vale **só para marcações novas**. As marcações já feitas guardam a duração e o preço do momento em que foram criadas.
- O cliente pode escolher **vários serviços na mesma marcação**: as durações e os preços somam-se.

## 4. Equipa

- O dono gere a equipa no ecrã **Equipa**. Para cada profissional indica:
  - o nome e a cor na agenda;
  - os **serviços que faz**;
  - o horário;
  - as folgas;
  - se está ativo.
- Ao criar o negócio, é criado automaticamente o **primeiro profissional**, com o nome do dono. O dono pode mudar-lhe o nome.
- Um serviço novo fica, por defeito, atribuído a todos os profissionais ativos.
- **Horário do profissional:**
  - por defeito, é o horário do negócio;
  - se o profissional tiver horário próprio, conta só o tempo que está dentro dos dois, por isso as pausas do negócio continuam a valer.
- **Folgas:**
  - uma folga de um profissional só o fecha a ele;
  - um dia bloqueado no ecrã Horários fecha o negócio todo.
- Tem de haver sempre **pelo menos um profissional ativo**.
- **Não se pode desativar** um profissional com marcações futuras: primeiro trocam-se para outro profissional ou cancelam-se.
- Só se pode **apagar** um profissional sem histórico de marcações. Os outros desativam-se.

## 5. Agenda e horários

- **A agenda é do profissional, não do serviço.** Os serviços de um profissional partilham a agenda dele.
- Nunca pode haver duas marcações sobrepostas **para o mesmo profissional**. Com profissionais diferentes, vários clientes são atendidos à mesma hora.
- O limite de marcações por dia é o **tempo livre** de cada profissional, não um número fixo.
- O dono define:
  - horário de funcionamento por dia da semana (ex.: seg–sex 08:00–17:00);
  - pausas (ex.: almoço 12:00–13:00);
  - dias ou períodos bloqueados (folgas, feriados);
  - **intervalo entre marcações** (ex.: 10 min), acrescentado ao fim de cada marcação.
- Horários de início de **15 em 15 minutos**.
- Um horário só aparece ao cliente se **a duração total (serviços + intervalo) couber** no espaço livre.
- Antecedência mínima de **1 hora** e máxima de **30 dias**.
- Ao bloquear um dia que já tem marcações, o sistema avisa o dono para as remarcar.

### Divulgação e fotos

- No painel, o dono copia o link, envia-o por WhatsApp, descarrega o **QR code** ou imprime um **cartaz A4** com o QR para o balcão.
- **Fotos**: logótipo (recortado em quadrado), capa e galeria com até **12 fotos**. São reduzidas ao enviar (máx. 1600 px) para abrirem rápido com dados móveis. Aparecem na página do negócio e nos cartões do Explorar.

### No estabelecimento ou ao domicílio

- Em cada serviço, o dono escolhe **onde o faz**: no estabelecimento, ao domicílio, ou nos dois (o cliente escolhe).
- Só se juntam na mesma marcação serviços que se possam fazer no mesmo sítio. Um serviço só do estabelecimento e outro só ao domicílio marcam-se em separado.
- Regras do domicílio, decididas pelo dono:
  - **zonas** (municípios) que atende; sem nenhuma marcada, atende em todos;
  - **taxa de deslocação** opcional, somada ao total da marcação (o total guardado já a inclui);
  - **tempo de deslocação** (por defeito 30 min).
- Ao domicílio, o profissional fica ocupado **desde a saída até ao regresso**: [início − deslocação, fim + deslocação). A saída tem de ser dentro do horário de trabalho. A deslocação de volta substitui o intervalo entre marcações.
- O cliente indica a morada (município das zonas, bairro, morada e ponto de referência) ou escolhe uma das guardadas na conta (até 5).
- Remarcar mantém o sítio, a morada e a deslocação. As marcações ao balcão são sempre no estabelecimento.

## 6. Marcação

- Depois de escolher os serviços, o cliente escolhe **com quem**:
  - **"Qualquer disponível"**: vê as horas em que pelo menos um profissional está livre, e o sistema atribui a marcação ao profissional com **menos minutos marcados nesse dia**. Em caso de empate, fica com o primeiro da ordem da equipa;
  - **um profissional**: vê só as horas livres desse profissional.
- Só aparecem os profissionais que fazem **todos** os serviços escolhidos. Com um só profissional, este passo não aparece.
- A página da marcação e os emails dizem **quem vai atender**.
- Para marcar é preciso conta Cliente, criada ali mesmo:
  - **com o telefone** (por defeito): nome e telemóvel; recebe um **código de 6 dígitos** por SMS ou WhatsApp e, com o código certo, fica com conta. Sem email nem palavra-passe;
  - ou com **email e palavra-passe**, ou entrando numa conta que já tem.
- O cliente pode juntar observações.
- Antes de confirmar, o cliente vê as **regras do negócio** (tolerância, multa, prazo de cancelamento) e tem de marcar **"Li e aceito as regras"**.
- Cada telefone pode ter no máximo **2 marcações futuras ativas** no mesmo negócio.
- No fim, o cliente recebe um **código** (ex.: `AJ-4821`) e a marcação fica na sua conta. O email traz também um **link para gerir a marcação**.

### Área do cliente

- **Próximas** e **Histórico**: cada marcação é um cartão que estica para remarcar, cancelar, avisar "Vou atrasar", mandar mensagens ou reclamar.
- **Favoritos**: negócios e serviços, marcados com o coração na página do negócio.
- **Marcações antigas** feitas sem conta passam para a conta:
  - automaticamente, quando o cliente confirma o email e é o mesmo dessas marcações;
  - ou com "Adicionar marcação": código + telefone da marcação (máximo de 5 tentativas em 15 minutos).
  - automaticamente, quando o cliente confirma o telefone com o código: passam as marcações com esse telefone.
  - O telefone escrito à mão não chega: só conta depois de confirmado com o código.

### Entrar com o telefone

- Só para contas Cliente; as contas Empresa entram com email.
- Criar conta Cliente: na página **Criar conta** ("Quero marcar"), o telefone é a opção por defeito (nome, número e código); o email e a palavra-passe ficam como alternativa. Se o número já tem conta confirmada, aparece "Já existe uma conta associada a esse número" e não entra (para isso há a página Entrar). Na página Entrar e na marcação, a conta é criada na primeira vez.
- Só números de telemóvel angolanos (9 dígitos, começam por 9).
- O código vale **10 minutos**, aceita **5 tentativas** erradas e cada pedido novo anula o anterior.
- Pedir outro código: espera de 1 minuto, no máximo 5 por hora para o mesmo número.
- Uma conta criada com email e um telefone por confirmar **não** passa para quem recebe o código: fica uma conta nova, para ninguém entrar na conta de outra pessoa por ter escrito o número errado.

### Entrar com Google

- Botão "Continuar com Google" na entrada, no registo (Cliente ou Empresa) e no último passo da marcação. Só aparece com as chaves configuradas.
- Primeira vez, sem conta com esse email: cria uma conta do tipo escolhido no registo (na entrada e na marcação, **Cliente**) com o nome e o email do Google, o email já confirmado e sem palavra-passe. As marcações antigas com esse email passam para a conta.
- Já há conta com esse email:
  - no **registo** nunca entra (o registo só cria contas novas): aparece um alerta e a pessoa fica no registo, com o que tinha escolhido.
    - Conta do mesmo tipo: "Já existe uma conta associada a esse email".
    - Conta do outro tipo: o email já está associado a uma conta Empresa (ou Cliente).
  - na **marcação**, se a conta é Empresa, não entra e aparece o mesmo alerta; se é Cliente, entra.
  - na página **Entrar**, a conta fica ligada ao Google e entra.
  - Se o email dessa conta ainda não estava confirmado, a palavra-passe e o telefone deixam de dar acesso (a conta podia ter sido criada por outra pessoa com este email).
- A meio de uma marcação, a escolha (serviços, profissional, dia, hora, local e observações) fica guardada e o cliente volta ao último passo, se a hora ainda estiver livre.
- O telefone continua a ser pedido na marcação.

### Estados

```
Confirmada ──► Concluída
           ├─► Cancelada (pelo cliente ou pelo dono)
           └─► Não compareceu
```

## 7. Cancelar e remarcar

- O cliente pode cancelar ou remarcar na sua conta (ou pelo link) até **2 horas antes**.
- Depois desse prazo, só o dono pode alterar.
- **Remarcar** mantém a **mesma marcação** (mesmo código e mesmo link): só mudam o dia e a hora. O novo horário tem de estar livre e respeitar as mesmas regras (antecedência mínima, limite de dias). O dono e o cliente recebem email.
  - Se o cliente escolheu um profissional, continua com esse profissional. Se escolheu "Qualquer disponível", o sistema pode atribuir outro.
- **Trocar profissional** (só o dono): passa a marcação para outro profissional que faça os serviços e esteja livre a essa hora. O dia e a hora mantêm-se, e o cliente recebe um email.
- **Cancelamento pelo dono**: o cliente **não é penalizado** e recebe um email com o link para escolher outro horário.

## 8. Chegada e atrasos

- Quando o cliente chega, o dono carrega em **"Cliente chegou"**; o sistema regista a hora exata.
- **Atraso = hora de chegada − hora marcada.**
- **Tolerância** configurável pelo dono (padrão: **15 min**).
- Em caso de atraso, o atendimento pode ser encurtado para não prejudicar o cliente seguinte.

### Multa por atraso (opcional)

- **Desligada por defeito.** O dono decide se a ativa.
- Aplicada **uma única vez** quando o atraso ultrapassa a tolerância.
- Tipo escolhido pelo dono: **valor fixo** (ex.: 500 Kz) ou **percentagem** do valor da marcação (ex.: 10%).
- O sistema **sugere** a multa; o dono pode **aplicar ou perdoar**, caso a caso.
- Se o cliente avisou do atraso com antecedência, isso fica visível para ajudar o dono a decidir.
- Tudo fica registado (hora de chegada, minutos de atraso, multa aplicada ou perdoada).

## 9. Faltas

- Falta = o cliente não aparece e a tolerância passa. O sistema sugere e o dono marca **"Não compareceu"**.
- **Não há multa por falta** (o pagamento é presencial; não há como cobrar).
- As faltas contam por telefone e **por negócio**:
  - 1.ª e 2.ª falta → aviso por email;
  - **3.ª falta → bloqueio** para marcar online nesse negócio.
- No ecrã **Clientes**, o dono pode **desbloquear** (as faltas voltam a zero) ou **bloquear manualmente** alguém que não quer que marque online.
- Um cliente bloqueado pode sempre ser marcado ao balcão.
- O cliente que aparece noutro dia não tem marcação válida: a original fica como falta e, havendo vaga, o dono regista uma **marcação ao balcão**.
- Na **marcação ao balcão**:
  - o dono escolhe o profissional, ou deixa o sistema escolher quem está livre;
  - pode marcar fora do horário, mas nunca por cima de outra marcação do mesmo profissional.

## 10. Pagamento

- **Presencial, depois do atendimento** (dinheiro, TPA ou transferência).
- A app **não recebe dinheiro**: o dono regista **"Pago"**, o **método** e o **valor final** (serviços + multa, se houver).
- Pagamento online (ex.: Multicaixa Express) é uma **melhoria futura**.

## 11. Mensagens e avisos

- **Aviso geral do negócio**: mostrado na página pública (ex.: "Hoje fechamos às 15h").
- **Mensagens por marcação**, nos dois sentidos:
  - dono → cliente (ex.: "Vou atrasar 20 min", "Preciso de remarcar");
  - cliente → dono: botão **"Vou atrasar"** (5/10/15/30 min + texto) e mensagem livre.
- O cliente recebe as mensagens por email e vê-as na página da marcação; o dono vê-as no painel com alerta.
- Não é um chat completo: são mensagens curtas ligadas a cada marcação.

## 12. Reclamações (privadas)

- O cliente reclama no **link privado da marcação**, depois de a marcação estar **concluída**.
- O prazo é de **7 dias** depois da marcação, com **uma reclamação por marcação**.
- O cliente reclama **do serviço**, **do profissional que o atendeu**, ou dos dois, e descreve o que aconteceu.
- **Só o dono vê a reclamação.** Não é pública e os profissionais não lhe têm acesso.
- O dono recebe um email e vê as reclamações no ecrã **Reclamações**, filtráveis por estado e por profissional.
- O dono responde e o cliente recebe a resposta por email. A resposta também fica no link da marcação, para quem não tem email.
- A reclamação fica **aberta** ou **resolvida**, e o dono pode reabri-la.
- No ecrã Equipa, cada profissional mostra quantas reclamações recebeu e quantas estão por resolver.

## 13. Notificações (email, SMS e WhatsApp)

- Cada aviso vai por **email** (se a pessoa tiver) e por **SMS ou WhatsApp** (texto curto com o link), conforme `config/messaging.php`.
- O dono recebe os avisos por SMS no telefone da conta ou, se não tiver, no do negócio (desligável).

- Confirmação da marcação (cliente) e nova marcação (dono).
- Cancelamento ou remarcação (para a outra parte).
- Troca de profissional (para o cliente).
- Lembretes: o comando `bookings:send-reminders` corre de 10 em 10 minutos (06:00–21:00). Cada marcação recebe **um** lembrete na véspera e **um** umas 2 horas antes (só por SMS/WhatsApp, e não para quem marcou há menos de 2 horas).
- Mensagens novas (para a outra parte).
- Aviso de falta, com o número de faltas e o limite.
- Reclamação nova (para o dono) e resposta à reclamação (para o cliente).
- Marcações ao balcão sem email recebem só o SMS/WhatsApp.
- Os emails saem **pela fila**, depois de a marcação ficar gravada, com até 3 tentativas. Uma falha no envio **nunca impede** a marcação.

## 14. Melhorias futuras

- Contas de profissional (Fase 3), vagas e perfis (Fase 4): ver [docs/PLANO-EQUIPA.md](docs/PLANO-EQUIPA.md).
- Pagamento online.
- Serviços em grupo (várias pessoas ao mesmo tempo).
