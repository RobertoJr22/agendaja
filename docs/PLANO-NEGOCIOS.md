# Plano: todo o tipo de negócios

Hoje o AgendaJá serve negócios que **atendem por marcação**: barbearias, salões, clínicas, estética.

O objetivo é que sirva **todos os negócios de que uma comunidade precisa**: onde comer, onde dormir, onde tratar da saúde, do carro, das compras. Um morador, um visitante ou um turista abre o app, escolhe a zona e encontra tudo o que lá existe, sem andar a pesquisar na internet. E cada um desses negócios gere o seu trabalho no app, como os negócios que já lá estão.

Cada fase é implementada, testada e publicada antes de começar a seguinte.

| Fase | O que traz | Estado |
|---|---|---|
| A | Modelo **Contacto** e as categorias novas | feita |
| B | Modelo **Mesa/lugar** (restaurantes, campos, salas) | feita |
| C | Modelo **Quarto** (residenciais, hotéis, rent-a-car) | feita |
| D | No modelo Quarto, alugar **por horas, dias ou meses** | feita |

Este plano vem antes das Fases 3 e 4 de [PLANO-EQUIPA.md](PLANO-EQUIPA.md) (profissionais com conta, vagas e feed).

---

## A ideia: 4 modelos, não 40 tipos de negócio

Os negócios parecem todos diferentes, mas funcionam de **4 maneiras**. Cada maneira é um **modelo**: uma forma de o dono gerir e de o cliente reservar.

| Modelo | O dono gere | O cliente faz | Exemplos | Estado |
|---|---|---|---|---|
| **Serviço** | Serviços, profissionais e horários | Escolhe o serviço e a hora | Salão, clínica, oficina | **já existe** |
| **Contacto** | A página: fotos, horário, menu ou catálogo, WhatsApp | Vê a informação e contacta | Farmácia, loja, café | Fase A |
| **Mesa/lugar** | Mesas, campos ou salas e quantas pessoas cabem | Escolhe quantas pessoas e a hora | Restaurante, campo de padel | Fase B |
| **Quarto** | Quartos ou viaturas, preço por dia e ocupação | Escolhe a data de entrada e de saída | Residencial, rent-a-car | Fase C |

- **Cada categoria está ligada a um modelo.** O dono escolhe "Restaurante" e o app já sabe que é Mesa/lugar.
- Algumas categorias podem usar **um segundo modelo**, à escolha do dono (por exemplo, um bar pode aceitar reservas de mesa ou ficar só com Contacto). A lista está mais abaixo.
- **Juntar uma categoria nova** é só dizer qual é o seu modelo. Não é preciso construir nada.
- Dentro do mesmo modelo, só mudam as palavras: um restaurante tem "mesas", um campo de padel tem "campos"; uma residencial tem "quartos", um rent-a-car tem "viaturas".

### O que é igual para todos os modelos
- Conta e entrada: telefone com código, Google ou email.
- Página do negócio: nome, categoria, fotos (logótipo, capa, galeria), horário, morada com mapa, ponto de referência.
- Aparecer no **Explorar**, com os mesmos filtros.
- Partilhar o link, o QR code e o cartaz para o balcão.
- Avisos por SMS/WhatsApp e email, lembretes, faltas e bloqueio (nos modelos com reserva).
- Área do cliente: as suas reservas, favoritos, remarcar e cancelar.

### A página inicial
Fica como está. Já mostra o essencial.

### O Explorar
Já tem pesquisa, categoria, município, "Aberto agora", preço e "Ao domicílio". Com este plano:
- as categorias aparecem **agrupadas** (Comer e beber, Dormir, Saúde, Beleza, Carro, Compras, Serviços, Lazer, Educação), porque passam a ser muitas;
- novo filtro **"Reserva online"**, para mostrar só quem aceita reservas;
- o cartão de cada negócio mostra o botão certo para o seu modelo: **Marcar**, **Reservar mesa**, **Ver quartos** ou **Contactar**.

---

## Fase A: modelo Contacto

Para os negócios em que não se reserva: a pessoa só quer saber **onde fica, se está aberto, o que tem e como falar com eles**.

### O dono gere
- A página do negócio (o que já é comum a todos).
- **Menu ou catálogo** (opcional): uma lista de artigos com nome, preço e foto. Ex.: pratos de um café, produtos de uma loja.
- **Como ser contactado:** WhatsApp, chamada ou os dois.

### O cliente faz
- Vê as fotos, o horário ("Aberto agora" / "Fecha às 22:00"), o menu ou catálogo e o mapa.
- Toca em **WhatsApp** (abre a conversa com uma mensagem já escrita, "Olá, vi o vosso negócio no AgendaJá…") ou em **Ligar**.
- Guarda nos favoritos.

### Regras
- Sem reservas, por isso sem faltas nem bloqueios.
- O dono pode passar mais tarde para um modelo com reservas, se a categoria o permitir.
- É o modelo **mais rápido de configurar** (5 minutos) e serve para encher o Explorar de uma zona.

---

## Fase B: modelo Mesa/lugar

Para reservar **um lugar para um grupo**, a uma hora: mesas, campos, salas.

### O dono gere
- **Reservas ligadas ou desligadas**: um interruptor "Aceitar reservas online". Desligado, a página fica como no modelo Contacto (menu, horário, WhatsApp e Ligar), mas as zonas, as mesas e as regras **ficam guardadas** para quando voltar a ligar. Também se pode desligar só uma zona (ex.: a Sala VIP só por telefone).
- **Zonas**: ex.: Sala principal, Esplanada, Sala VIP, Campo 1. Cada zona pode ter, se o dono quiser:
  - descrição (ex.: "Sala reservada, com ar condicionado");
  - **consumo mínimo** por mesa (ex.: 50.000 Kz), mostrado antes de confirmar;
  - **mínimo de pessoas** (ex.: só grupos de 6 ou mais);
  - **só por telefone** (a zona não aparece na reserva online).
- **Lugares** (mesas, campos): nome e quantas pessoas cabem (mínimo e máximo), dentro de uma zona. Uma mesa VIP sozinha é uma zona "VIP" com uma só mesa.
- **Duração da reserva**, por negócio: ex.: 2 horas num restaurante, 1 hora num campo.
- **De quanto em quanto tempo** se pode reservar: ex.: às horas certas e às meias.
- **Grupo máximo online**: grupos maiores são encaminhados para contactar o negócio.
- **Reservas** (no menu do painel): as reservas do dia com o grupo, a mesa e a zona. Botões **Chegou**, **Já saiu** (a mesa fica livre logo), **Não compareceu**, **Mudar de mesa** e **Cancelar**.
- **Reserva ao balcão**: para quem ligou ou chegou sem reserva. O dono pode reservar fora das regras online (fora de horas, grupos grandes, zonas só por telefone) e escolher a mesa; só não pode pôr dois grupos na mesma mesa à mesma hora.
- **Clientes**: a mesma lista dos negócios de serviços, para ver as faltas e desbloquear.

### O cliente faz
- Escolhe o **número de pessoas**, o dia e a hora.
- Escolhe a **zona** ou "Qualquer uma". Vê as regras da zona (consumo mínimo, mínimo de pessoas) antes de confirmar.
- Vê só as horas em que há um lugar livre onde o grupo cabe.
- Confirma com a sua conta (telefone, Google ou email).

### Regras
- O sistema escolhe, na zona escolhida, o **lugar mais pequeno onde o grupo cabe** (um casal não fica com a mesa de 8).
- Desligar as reservas não cancela as que já existem: continuam válidas e aparecem na agenda. Só deixam de entrar novas.
- Com as reservas desligadas, o negócio não aparece no filtro "Reserva online" do Explorar.
- Um lugar só está livre se a reserva couber inteira antes da próxima reserva desse lugar.
- Atraso e faltas: as mesmas regras de hoje (tolerância, "Não compareceu", bloqueio à 3.ª falta), mas **sem multa por atraso** (não há valor marcado). Depois da tolerância, a mesa pode ser dada a outro cliente.
- Sem preço na reserva: o cliente paga o que consumir, no local. O menu, se houver, aparece na página.
- Uma reserva não se remarca online: o cliente cancela (dentro do prazo) e faz outra.
- Mudar de modelo nas definições só é possível sem marcações ou reservas por fazer.

### Decidir mais tarde
- Juntar mesas para grupos grandes.
- Sinal pago online para garantir a reserva.
- Fotos de cada zona, horário próprio por zona (ex.: esplanada só até às 22:00) e reservar a zona inteira (festas, jantares de empresa).

---

## Fase C: modelo Quarto

Para reservar **uma unidade por dias**: quartos, apartamentos, viaturas, salões de festas.

### O dono gere
- **Tipos de unidade**: ex.: "Quarto duplo", "Suite", "Toyota Hilux". Cada tipo tem fotos, descrição, comodidades, quantas pessoas leva e o **preço por noite** (ou por dia).
- **Quantas unidades** tem de cada tipo.
- **Hora de entrada e de saída** (check-in e check-out).
- **Estadia mínima** (ex.: 2 noites).
- **Bloquear datas** de uma unidade (obras, manutenção).
- Um **calendário de ocupação** para ver o que está livre e ocupado.

### O cliente faz
- Escolhe a **data de entrada**, a **data de saída** e quantas pessoas.
- Vê os tipos com unidades livres em **todas** essas noites, com o **preço total**.
- Reserva com a sua conta.

### Regras
- Uma unidade só se reserva se estiver livre em todas as noites pedidas.
- Pagamento no local, como hoje.
- Cancelar: até um número de dias antes, definido pelo dono.
- Faltas: se o cliente não aparece no dia de entrada, o dono marca "Não compareceu" e as noites ficam livres.
- Saída antes do previsto: o dono regista a saída e o pagamento, e as noites que faltavam ficam livres.
- O dono vê tudo em **Reservas**: quem entra, quem sai e quem está hospedado em cada dia, o calendário dos próximos 14 dias, **mudar de unidade** (o preço não muda) e a **reserva ao balcão** (fora das regras online, mas nunca duas estadias na mesma unidade).
- Rent-a-car e salões contam por **dia** (o último dia conta); os outros contam por **noite**.

### Decidir mais tarde
- Preços por época (ex.: mais caro em dezembro).
- Sinal pago online.

---

## Fase D: alugar por horas, dias ou meses

Para o modelo Quarto servir também rent-a-car, salões e alugueres longos.

### O dono
- Liga as formas de alugar que quer: **por hora**, **por dia** (ou noite) e **por mês**. Pelo menos uma.
- Em cada tipo põe o **preço** de cada forma ligada.
- Por hora: **mínimo de horas** e **tempo de preparação** entre dois clientes (ex.: 30 min para limpar e abastecer).
- Já vem ligado conforme o negócio: hotel, residencial e rent-a-car por dia/noite; apartamento por noite e mês; salão de festas por hora e dia.

### O cliente
- Escolhe primeiro **Por horas**, **Por dias/noites** ou **Por meses** (só o que o dono ligou).
- Por horas: o dia, quantas horas e a hora de início, **dentro do horário do negócio**, de meia em meia hora, acabando antes de fechar.
- Por meses: o dia de início e **de 1 a 6 meses**. Um mês é um **mês de calendário** (de 10 de janeiro a 10 de fevereiro; quem começa a 31 acaba no último dia do mês). Para mais de 6 meses, fala com o negócio.

### Regras
- Uma unidade só se reserva se estiver livre durante **todo** o tempo pedido.
- Entre um aluguer à hora e um por noites contam as horas: o quarto pode ser usado de manhã e receber o hóspede da noite à hora de entrada.
- **Paga-se no início** (à chegada ou no levantamento) o período todo. Sem prestações. O dono aponta o que recebeu em **Chegou/Levantou**; o que faltar cobra-se na saída.
- Na devolução ou saída, o dono pode apontar um **extra** (atraso, combustível, danos, minibar), com o motivo.
- Renovar: o dono carrega em **Prolongar** (mais horas, noites/dias ou meses na mesma unidade, se estiver livre a seguir) e o novo período paga-se por inteiro.
- Quem devolve antes da hora liberta o resto do tempo (o que pagou não muda).
- Ao balcão, o dono também reserva por horas, dias ou meses (sem o limite de 6 meses).
- A caução fica para mais tarde.

---

## Categorias e o seu modelo

**Serviço** já existe; os outros chegam nas Fases A, B e C. Quando a categoria permite um segundo modelo, aparece entre parênteses.

No app, cada linha é uma categoria (ex.: "Oficina e mecânico"). Os outros nomes da linha (pneus, eletricista auto…) não aparecem na lista, mas a pesquisa do Explorar encontra-os.

### Comer e beber
| Categoria | Modelo |
|---|---|
| Restaurante, marisqueira, churrasqueira | Mesa/lugar (ou Contacto) |
| Café, pastelaria, padaria | Contacto |
| Bar, lounge, discoteca | Contacto (ou Mesa/lugar) |
| Roulote, comida de rua, takeaway | Contacto |

### Dormir
| Categoria | Modelo |
|---|---|
| Hotel, residencial, hospedaria, guest house | Quarto |
| Apartamento ou casa por dias | Quarto |

### Saúde
| Categoria | Modelo |
|---|---|
| Farmácia | Contacto |
| Clínica, consultório, dentista, laboratório de análises | Serviço |
| Ótica | Serviço (ou Contacto) |

### Beleza e bem-estar *(já no app)*
| Categoria | Modelo |
|---|---|
| Barbearia, salão, unhas, estética, maquilhagem, massagem, spa, tatuagem | Serviço |
| Ginásio, aulas de dança, personal trainer | Serviço |

### Carro e transporte
| Categoria | Modelo |
|---|---|
| Lavagem de carros | Serviço |
| Oficina, mecânico, pneus, eletricista auto | Serviço |
| Rent-a-car | Quarto (as viaturas são as unidades) |
| Bomba de combustível | Contacto |

### Compras
| Categoria | Modelo |
|---|---|
| Supermercado, mercado, cantina | Contacto |
| Roupa, calçado, eletrónica | Contacto |
| Loja de operadora (Unitel, Africell, Movicel) | Contacto |

### Serviços do dia a dia
| Categoria | Modelo |
|---|---|
| Reparação de telemóveis e computadores | Serviço |
| Lavandaria, engomadoria | Serviço (ou Contacto) |
| Alfaiate, costureira, sapateiro | Serviço |
| Papelaria, reprografia, cybercafé | Contacto |
| Canalizador, eletricista, pedreiro | Serviço (ao domicílio) |

### Lazer e eventos
| Categoria | Modelo |
|---|---|
| Campo de futebol, padel, basquetebol | Mesa/lugar |
| Salão de festas, espaço para eventos | Quarto (por dia) |
| Praia, piscina, parque | Contacto |
| Fotógrafo, DJ, decorador, catering | Serviço |

### Educação
| Categoria | Modelo |
|---|---|
| Explicações, escola de condução, línguas, informática | Serviço |

---

## Decidir mais tarde
- **Zona de lançamento:** começar por uma só zona (ex.: Talatona ou Kilamba) com muitos negócios de todo o tipo, em vez de poucos espalhados por Luanda.
- **Páginas criadas pela equipa AgendaJá:** para encher o Explorar mais depressa, criar páginas Contacto de negócios que ainda não se registaram, que o dono depois "reclama" e passa a gerir.
- **Informação desatualizada:** como garantir que horários e contactos estão certos (lembrar o dono, os clientes avisarem).
- **Avaliações** dos clientes.
- **Mapa** no Explorar, com os negócios à volta.
- **Planos e preços:** o modelo Contacto grátis; as reservas online, o destaque na zona e o sinal online pagos.
