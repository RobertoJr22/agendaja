# AgendaJá — Guia Visual

Princípios: **moderno, limpo, bem organizado, mobile-first**, com animações curtas e discretas.

## Cores

| Uso | Token | Valor |
|---|---|---|
| Marca / ações principais | `brand-600` | `#009e89` |
| Marca no modo escuro | `brand-400` | `#1ee0bf` |
| Avisos, multas, pendentes | `highlight-500` | `#f59e0b` |
| Texto e superfícies | `zinc-50` … `zinc-950` | neutros |

- Os componentes Flux usam `accent`, que aponta para a cor da marca.
- Modo escuro automático (segue o sistema; o utilizador pode mudar nas definições).

## Tipografia

- **Plus Jakarta Sans** (400–800), carregada de `fonts.bunny.net` (sem rastreio).
- Títulos: 700–800, tracking ligeiramente apertado. Texto: 400–500.

## Superfícies

- `card` — cartão com cantos de 1.25rem, borda subtil e sombra suave.
- `card-interactive` — sobe 2px e ganha sombra ao passar o rato; encolhe 1% ao clicar.

## Animações

| Classe | Uso | Duração |
|---|---|---|
| `animate-fade-up` | Entrada de secções e cartões | 450ms |
| `animate-fade-in` | Mensagens, alertas | 300ms |
| `animate-scale-in` | Modais, passos do formulário | 350ms |
| `animate-pop` | Ícone de sucesso na confirmação | 500ms |
| `stagger` | Lista em cascata (60ms entre itens) | — |

- Curva padrão `--ease-smooth` (saída suave, sem ressalto exagerado).
- Com **"reduzir movimento"** ativo no sistema, todas as animações são desligadas.

## Layout responsivo

- Desenhado primeiro para **telemóvel** (360px), depois `sm` 640px, `md` 768px, `lg` 1024px.
- Página pública de marcação: uma coluna no telemóvel; resumo fixo ao lado no computador.
- Painel do dono: menu lateral no computador; menu recolhível no telemóvel.
- Alvos de toque com pelo menos 44px de altura.
