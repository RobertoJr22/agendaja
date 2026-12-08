# Plano: equipa, clientes e rede profissional

Este documento descreve a evolução do AgendaJá em 4 fases.

O ponto de partida é **um negócio com uma só agenda**. O objetivo é chegar a uma **plataforma onde clientes encontram negócios, e negócios encontram profissionais**.

Cada fase é implementada, testada e publicada antes de começar a seguinte.

| Fase | O que traz | Estado |
|---|---|---|
| 1 | Equipa dentro do negócio: uma agenda por funcionário | **concluída** |
| 2 | Clientes com conta, zona Explorar e serviços ao domicílio | feita |
| 3 | Profissionais com conta (convite), regra do tempo | planeada |
| 4 | Vagas, perfis, feed e conversas | planeada |

Antes das Fases 3 e 4 vem o plano para **todo o tipo de negócios** (restaurantes, residenciais, lojas…): ver [PLANO-NEGOCIOS.md](PLANO-NEGOCIOS.md).

As **reclamações privadas** estavam pensadas para a Fase 2, mas foram antecipadas e já estão feitas: ver a secção 12 de [REGRAS.md](../REGRAS.md).

---

## Fase 1: Equipa dentro do negócio

O dono regista os funcionários do negócio.

Nesta fase, cada funcionário é apenas um **registo** (nome, serviços, horário). Ainda não tem conta.

### Funcionários
- O dono gere a equipa no ecrã **Equipa**. Para cada funcionário indica:
  - o nome e a cor que o identifica na agenda;
  - os serviços que faz;
  - o horário semanal (por defeito, o do negócio);
  - se está ativo.
- Tem de haver sempre **pelo menos um funcionário ativo**.
- Ao criar o negócio, é criado automaticamente o primeiro funcionário, com o nome do dono.
  - O dono pode mudar-lhe o nome. Se trabalhar sozinho, esse registo representa-o enquanto profissional.
  - O dono continua a não ser um funcionário: é apenas um registo de agenda.
- As marcações que já existem passam para esse primeiro funcionário.
- Não se pode desativar um funcionário que tenha **marcações futuras**. Primeiro, o dono troca-as para outro funcionário ou cancela-as.

### Marcação pelo cliente
- Depois de escolher os serviços, o cliente escolhe **"Qualquer disponível"** ou um funcionário.
  - Só aparecem os funcionários que fazem **todos** os serviços escolhidos.
  - Se o negócio tiver um só funcionário, este passo não aparece.
- **Com um funcionário escolhido**, o cliente vê só as horas livres dessa pessoa.
- **Com "Qualquer disponível"**:
  - o cliente vê as horas em que **pelo menos um** funcionário está livre;
  - o sistema atribui a marcação ao funcionário com **menos minutos marcados nesse dia**;
  - em caso de empate, fica com o primeiro da lista da equipa.
- A página da marcação e os emails dizem **quem vai atender**.
- **Remarcar:**
  - se o cliente escolheu um funcionário, mantém-se o mesmo funcionário;
  - se escolheu "Qualquer disponível", o sistema volta a atribuir.

### Capacidade
- O limite é o **tempo livre** de cada funcionário. Não existe um número fixo de marcações por dia.
- Uma hora só está livre se o serviço **couber inteiro** na agenda do funcionário. A conta tem em conta:
  - o horário de trabalho, as pausas e as folgas;
  - os dias em que o negócio está fechado;
  - as marcações que o funcionário já tem;
  - o intervalo entre clientes.
- Duas marcações à mesma hora são permitidas **com funcionários diferentes** e proibidas **com o mesmo funcionário**.

### Ecrãs do dono
- **Agenda:** filtro por funcionário, e cada marcação mostra quem atende.
- **Trocar funcionário:** só para outro funcionário que esteja livre e faça os serviços. O cliente recebe um email.
- **Balcão:** o dono escolhe quem atende, ou deixa o sistema escolher.
- O dono continua a ser **o único** que regista chegada, multa, pagamento, falta e cancelamento.

---

## Fase 2: Clientes com conta, Explorar e domicílio (feita)

Com muitos negócios na plataforma, o cliente precisa de um sítio para **procurar e escolher**, e de uma **conta** para gerir as marcações sem links.

Há **dois tipos de conta**:
- **Empresa:** o dono do negócio. Gere serviços, equipa, horários e marcações, como até agora.
- **Cliente:** quem marca serviços. Não cria negócios.

Os funcionários continuam a ser registos criados pelo dono, sem conta.

### 2a. Conta Cliente e área do cliente (feito)
- **Marcar online exige conta Cliente.**
  - O registo faz-se **dentro da marcação**: no último passo, quem ainda não tem conta cria-a ali (nome, telefone, email e palavra-passe), ou entra com a que já tem, sem perder o que escolheu.
  - Uma conta Empresa não marca como cliente: tem de entrar com uma conta Cliente.
- **Marcação ao balcão** (o cliente aparece pessoalmente ou liga, e é o dono que regista no painel): continua **sem conta**.
- **Área do cliente:**
  - **Próximas marcações** em cartões que **esticam para gerir ali mesmo**: remarcar, cancelar, "Vou atrasar", mensagens. Deixa de ser preciso guardar ou colar links.
  - **Histórico:** marcações passadas, com "Marcar de novo" e reclamação até 7 dias depois.
  - **Favoritos:** negócios e serviços.
  - **Perfil:** nome, telefone, email e palavra-passe.
- O link privado de cada marcação continua nos emails, como alternativa.
- **Marcações antigas, feitas sem conta, passam para a conta:**
  - automaticamente, quando o cliente **confirma o email** e esse email é o mesmo das marcações;
  - ou com **"Adicionar marcação"**: o cliente escreve o **código e o telefone** da marcação, e as marcações desse telefone nesse negócio passam para a conta.
  - Só o telefone não chega: sem uma verificação por SMS, qualquer pessoa podia escrever o número de outra e ver ou cancelar as marcações dela. (Depois juntou-se a entrada com o telefone e código por SMS/WhatsApp: com o número confirmado, as marcações passam.)
- As faltas e o bloqueio continuam a contar **por negócio**, pelo telefone.

### 2b. Zona Explorar (feito)
- **Pesquisa** por nome do negócio ou do serviço.
- **Filtros:** categoria, município, "Aberto agora", preço e "Ao domicílio" (com o município, mostra só quem atende lá).
- **Resultados em cartões:** nome, categoria, bairro, "desde X Kz", se atende ao domicílio e a próxima hora livre.
- **Página do negócio:** serviços, equipa, horário, morada com mapa (OpenStreetMap) e um botão "Abrir no Google Maps".
- O dono indica a **categoria** e a **localização** do negócio: município, bairro, morada, ponto de referência e o sítio no mapa.
- **Categorias:** uma lista definida pelo AgendaJá (Barbearia, Salão, Unhas, Estética, Massagem, Clínica…) e a opção **"Outro"**, em que o dono escreve a sua.

### 2c. No local ou ao domicílio (feito)
- Em cada serviço, o dono escolhe **onde atende**: no estabelecimento, ao domicílio, ou os dois (o cliente escolhe).
- **No estabelecimento:** o cliente vê a morada, o ponto de referência e o mapa antes de marcar.
- **Ao domicílio:**
  - o cliente indica a morada (ou escolhe uma das guardadas no perfil) e um ponto de referência;
  - o dono define as **zonas que atende** (municípios);
  - **taxa de deslocação**, se o dono quiser: sem taxa, ou com um valor que se soma ao preço;
  - **tempo de deslocação** antes e depois do serviço, definido pelo dono, em que o profissional fica ocupado. Assim o sistema não marca outro cliente enquanto o profissional ainda está a caminho ou a voltar.

---

## Fase 3: Profissionais com conta

### Tipos de conta
- A conta **Cliente** da Fase 2 passa a poder ser também **profissional** (conta Pessoa):
  - pode trabalhar como funcionário num ou mais negócios;
  - continua a marcar serviços como cliente;
  - **não cria negócios.** Só uma conta Empresa tem negócio.
- A conta **Empresa** não pode ser funcionário. Se o dono também quiser trabalhar como funcionário, usa uma conta Cliente/Pessoa separada.

### Ligar um funcionário a uma conta
- Um registo de funcionário da Fase 1 pode ser **ligado a uma conta Pessoa**.
- A ligação faz-se por **convite**, e tem de ser **confirmada pelos dois lados**.
- Se a ligação terminar, o funcionário perde o acesso imediatamente. As marcações antigas ficam no histórico.

### O que um funcionário com conta pode fazer
- **Não altera dados.**
- Vê a sua agenda nesse negócio.
- Envia **mensagens** aos clientes das suas marcações.
- Envia **avisos**, por exemplo "Hoje não posso vir". Quem decide o que fazer é o dono.

### Regra do tempo
Cada atividade de uma pessoa só é aceite se ela tiver **tempo disponível**:
- pode trabalhar em vários negócios, mas os horários **não se podem sobrepor**;
- não pode marcar um serviço, como cliente, numa hora em que está a trabalhar.

As marcações ao balcão, feitas pelo dono sem conta, não entram nesta regra.

---

## Fase 4: Vagas, perfis, feed e conversas

### Perfil do profissional (conta Pessoa)
- Postagens.
- Aptidões e experiência.
- Informações pessoais, como a idade, que é opcional.

### A empresa procura funcionários
1. A empresa publica uma **vaga** no feed.
2. A pessoa vê a vaga e **manifesta interesse**.
3. Quando o dono entra em contacto, abre-se uma **conversa** entre os dois.

### O profissional mostra-se
1. A pessoa publica **posts e anúncios** sobre o seu trabalho.
2. A empresa vê-os no feed, abre o **perfil** e avalia.
3. A empresa **manifesta interesse**.
4. Quando a pessoa **aceita**, abre-se uma conversa.

### Contratação
- No fim da conversa, o dono carrega em **"Adicionar à equipa"**.
- A entrada para a equipa tem de ser **confirmada pelos dois lados**.
- A pessoa passa a funcionário desse negócio, ligada à sua conta Pessoa (ver a Fase 3).
- A regra do tempo continua a valer: o horário de trabalho não pode sobrepor-se a outro emprego.

---

## Decidir mais tarde
- Funcionário pode ver a agenda dos colegas (só leitura)?
- Limite opcional de marcações por dia por funcionário.
- Funcionário registar chegada e pagamento com permissão do dono.
