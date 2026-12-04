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

- **Dono do negócio** — tem conta (login), gere serviços, horários, marcações e mensagens.
- **Cliente** — não precisa de conta. Marca pela página pública do negócio e gere a marcação por um link/código.

Na 1.ª versão, **cada conta tem um negócio** e **cada negócio tem uma única agenda** (uma pessoa a atender).

## 3. Serviços

- O dono cria quantos serviços quiser, cada um com **nome, duração, preço** e estado (ativo/inativo).
- A **duração é definida pelo dono, por serviço**. O cliente não escolhe a duração.
- Alterar a duração ou o preço de um serviço vale **só para marcações novas**. As marcações já feitas guardam a duração e o preço do momento em que foram criadas.
- O cliente pode escolher **vários serviços na mesma marcação**: as durações e os preços somam-se.

## 4. Agenda e horários

- **A agenda é da pessoa, não do serviço.** Todos os serviços partilham a mesma agenda.
- Nunca pode haver duas marcações sobrepostas.
- O dono define:
  - horário de funcionamento por dia da semana (ex.: seg–sex 08:00–17:00);
  - pausas (ex.: almoço 12:00–13:00);
  - dias ou períodos bloqueados (folgas, feriados);
  - **intervalo entre marcações** (ex.: 10 min), acrescentado ao fim de cada marcação.
- Horários de início de **15 em 15 minutos**.
- Um horário só aparece ao cliente se **a duração total (serviços + intervalo) couber** no espaço livre.
- Antecedência mínima de **1 hora** e máxima de **30 dias**.
- Ao bloquear um dia que já tem marcações, o sistema avisa o dono para as remarcar.

## 5. Marcação

- O cliente indica **nome, telefone e email** (todos obrigatórios) e, opcionalmente, observações.
- Antes de confirmar, o cliente vê as **regras do negócio** (tolerância, multa, prazo de cancelamento) e tem de marcar **"Li e aceito as regras"**.
- Cada telefone pode ter no máximo **2 marcações futuras ativas** no mesmo negócio.
- No fim, o cliente recebe um **código** (ex.: `AJ-4821`) e um **link para gerir a marcação**, também enviados por email.

### Estados

```
Confirmada ──► Concluída
           ├─► Cancelada (pelo cliente ou pelo dono)
           └─► Não compareceu
```

## 6. Cancelar e remarcar

- O cliente pode cancelar ou remarcar pelo link até **2 horas antes**.
- Depois desse prazo, só o dono pode alterar.
- **Remarcar** mantém a **mesma marcação** (mesmo código e mesmo link): só mudam o dia e a hora. O novo horário tem de estar livre e respeitar as mesmas regras (antecedência mínima, limite de dias). O dono e o cliente recebem email.
- **Cancelamento pelo dono**: o cliente **não é penalizado** e recebe um email com o link para escolher outro horário.

## 7. Chegada e atrasos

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

## 8. Faltas

- Falta = o cliente não aparece e a tolerância passa. O sistema sugere e o dono marca **"Não compareceu"**.
- **Não há multa por falta** (o pagamento é presencial; não há como cobrar).
- As faltas contam por telefone e **por negócio**:
  - 1.ª e 2.ª falta → aviso por email;
  - **3.ª falta → bloqueio** para marcar online nesse negócio.
- No ecrã **Clientes**, o dono pode **desbloquear** (as faltas voltam a zero) ou **bloquear manualmente** alguém que não quer que marque online.
- Um cliente bloqueado pode sempre ser marcado ao balcão.
- O cliente que aparece noutro dia não tem marcação válida: a original fica como falta e, havendo vaga, o dono regista uma **marcação ao balcão**.

## 9. Pagamento

- **Presencial, depois do atendimento** (dinheiro, TPA ou transferência).
- A app **não recebe dinheiro**: o dono regista **"Pago"**, o **método** e o **valor final** (serviços + multa, se houver).
- Pagamento online (ex.: Multicaixa Express) é uma **melhoria futura**.

## 10. Mensagens e avisos

- **Aviso geral do negócio**: mostrado na página pública (ex.: "Hoje fechamos às 15h").
- **Mensagens por marcação**, nos dois sentidos:
  - dono → cliente (ex.: "Vou atrasar 20 min", "Preciso de remarcar");
  - cliente → dono: botão **"Vou atrasar"** (5/10/15/30 min + texto) e mensagem livre.
- O cliente recebe as mensagens por email e vê-as na página da marcação; o dono vê-as no painel com alerta.
- Não é um chat completo: são mensagens curtas ligadas a cada marcação.

## 11. Notificações (email)

- Confirmação da marcação (cliente) e nova marcação (dono).
- Cancelamento ou remarcação (para a outra parte).
- Lembrete no dia anterior: o comando `bookings:send-reminders` corre de hora a hora (08:00–20:00) e cada marcação recebe **um só** lembrete.
- Mensagens novas (para a outra parte).
- Aviso de falta, com o número de faltas e o limite.
- Marcações ao balcão sem email não recebem nada.
- Uma falha no envio de email **nunca impede** a marcação: o erro fica registado no log.

## 12. Fora da 1.ª versão (melhorias futuras)

- Vários funcionários por negócio, cada um com a sua agenda.
- Pagamento online.
- Notificações por SMS/WhatsApp.
- Envio de emails em fila (queue) em vez de no momento do pedido.
- Serviços em grupo (várias pessoas ao mesmo tempo).
