# Plano: equipa, contas e rede profissional

Este documento descreve a evolução do AgendaJá em 3 fases.

O ponto de partida é **um negócio com uma só agenda**. O objetivo é chegar a uma **rede onde negócios e profissionais se encontram**.

Cada fase é implementada, testada e publicada antes de começar a seguinte.

| Fase | O que traz | Estado |
|---|---|---|
| 1 | Equipa dentro do negócio: uma agenda por funcionário | **concluída** |
| 2 | Contas Empresa e Pessoa, regra do tempo, reclamações | planeada |
| 3 | Vagas, perfis, feed e conversas | planeada |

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

## Fase 2: Contas Empresa e Pessoa

### Tipos de conta
- **Conta Empresa (dono)**
  - Representa o negócio: gere serviços, horários, equipa, marcações e reclamações.
  - **Não pode ser funcionário.** Se o dono também quiser trabalhar como funcionário, cria uma conta Pessoa separada.
- **Conta Pessoa (profissional e cliente)**
  - Pode trabalhar como funcionário num ou mais negócios.
  - Pode marcar serviços como cliente.
  - **Não cria negócios.** Só uma conta Empresa tem negócio.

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

Esta regra só se aplica quando a pessoa marca **com a sua conta**. Quem marca sem conta é um cliente como outro qualquer.

### Clientes
- Continua a ser possível **marcar sem conta**.
- As faltas contam **por negócio** e quem decide o que fazer é o dono, como acontece hoje.

### Reclamações (privadas)
- Ficam no link privado da marcação, depois de a marcação estar concluída.
- O prazo é de **7 dias**, com uma reclamação por marcação.
- O cliente reclama **do serviço**, **do profissional que o atendeu**, ou dos dois.
- **Só o dono vê a reclamação.** O profissional não a vê, e ela nunca é pública.
- O dono responde e o cliente recebe a resposta por email. A reclamação fica **aberta** ou **resolvida**.
- No ecrã do dono há uma lista de reclamações. Na ficha de cada funcionário aparece quantas reclamações recebeu.

---

## Fase 3: Vagas, perfis, feed e conversas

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
- A pessoa passa a funcionário desse negócio, ligada à sua conta Pessoa (ver a Fase 2).
- A regra do tempo continua a valer: o horário de trabalho não pode sobrepor-se a outro emprego.

---

## Decidir mais tarde
- Funcionário pode ver a agenda dos colegas (só leitura)?
- Limite opcional de marcações por dia por funcionário.
- Funcionário registar chegada e pagamento com permissão do dono.
