---
status: concluido
atualizado: 2026-08-02
owner: Felipe
tags: [verticais, advocacia, feats, area-e-controle]
---

# Área e número de controle no acervo

> **Status:** F1–F4 entregues (F1/F2/F4 em 2026-08-01, F3 fechada em 2026-08-02) · F5 **adiada por decisão**
> **Owner:** Felipe
> **Índice:** [`README.md`](README.md)

## Contexto

Dois campos vêm preenchidos em **201/201** registros do corpus e nenhum é usado:

| campo | exemplo | o que é |
|---|---|---|
| `area` | `"Cível"` | a área do feito (Cível, Criminal, Fazenda Pública…) |
| `controle` | `"2025/023962"` | número de controle do foro/distribuidor |

100% de preenchimento é raro. `area` é a única dimensão categórica confiável que a fonte entrega, e
é exatamente o eixo pelo qual o escritório separa trabalho — o advogado criminalista não quer ver a
execução fiscal na mesma lista.

`controle` é o protocolo que aparece nos ofícios e nas petições do foro. Serve para conferência
documental: é por ele que o usuário casa o que está na tela com o papel na mão.

## Estado atual

**Correção de 2026-08-01:** a captura **já existe**. `ProcessosDeRelacaoSimples::chavesExtras()` já
lista `area` e `controle`, e o dado já está em produção — **50/50 processos** do acervo têm as duas
chaves em `processos.extras`. O que falta é consumir.

- `processos.extras.area` e `processos.extras.controle` populados.
- Não há coluna `area` em `processos` — sem ela, filtrar exige varrer jsonb.
- `/app/processos/acervo` filtra por `monitorados` e `movimentados`; não há filtro por área.

## Plano de fases

- [x] **F1 — persistir.** Já feito pela captura genérica (`chavesExtras()`). Falta promover `area`
      a **coluna própria** (indexada junto de `user_id`) para virar filtro; `controle` fica em
      `extras` mesmo — não é dimensão de filtro, é dado de conferência.
- [x] **F2 — filtro por área** em `/app/processos/acervo`, no padrão de filtros do design system
      (`docs/design-system/README.md` §Filtros). Só listar as áreas que o acervo **daquele usuário**
      tem — filtro que oferece opção sem resultado é ruído.
- [x] **F3 — área no cabeçalho do processo**, como badge ao lado de classe/assunto, **e na linha
      do acervo** (faixa rotulada de `_linha-processo.blade.php`, campo próprio entre Tribunal e
      Foro/vara). Sem ela na linha, filtrar por "Criminal" devolvia um resultado que não se podia
      conferir na tela. A quebra final da faixa passou de `sm` para `lg`: seis rótulos em 640px
      viram seis colunas de uma palavra truncada cada.
- [x] **F4 — `controle` no detalhe**, no bloco "Onde tramita".
- [ ] **F5 — contagem por área** no painel `/app/processos` (carteira por área), se a massa real
      justificar. **Adiada em 2026-08-02 pela própria condição do plano:** o acervo de produção tem
      50 processos em **2 áreas** (48 Cível + 2 Criminal). Um gráfico de duas barras, uma delas com
      4% — moldura, não informação. Reabrir quando houver massa e mais de duas áreas.

## Testes

Em `tests/Feature/Monitoramento/VinculosENumerosTest.php`.

- [x] `area` e `controle` do corpus real chegam à persistência (`area` em coluna, `controle` em extras).
- [x] Filtro por área devolve só os processos daquela área **dentro do usuário**.
- [x] Filtro por área combina com busca textual e com `filtro=monitorados` sem se anular (AND).
- [x] Área ausente não quebra a tela nem some com a linha do acervo.
- [x] A linha do acervo mostra a área (asserção no `title=` da faixa, que o `<select>` do filtro
      não tem — prova que o dado está na LINHA, não só no filtro).
- [x] O `<select>` de área lista só as áreas do próprio acervo — nem as de outra conta.

## Decisões já tomadas

- **`area` é dimensão, `controle` é conferência.** Só `area` vira coluna e filtro; `controle` fica
  em `extras` e aparece no detalhe. Criar filtro por número de controle seria filtro de cardinalidade
  1 — inútil.
- **Sem normalizar o vocabulário de área.** Guardar como a fonte manda. Tribunal novo trará rótulo
  novo, e um mapa hardcoded viraria dívida no dia da expansão de cobertura.

## Decisões em aberto

- Se outra fonte processual (fora TJSP) não mandar `area`, o filtro passa a ter buraco. Decidir se
  processo sem área entra num balde "Não informada" ou fica fora do filtro.

## Log de progresso

- 2026-08-01 — doc aberto a partir da auditoria do corpus.
- 2026-08-02 — **F3 fechada.** A área entrou na faixa rotulada da linha do acervo — sem ela,
  filtrar por "Criminal" devolvia um resultado que não se podia conferir na tela. A quebra final da
  faixa passou de `sm` para `lg` (6 rótulos em 640px seriam 6 colunas truncadas). **F5 adiada**:
  2 áreas no acervo real não sustentam gráfico.
- 2026-08-01 — **F1–F4 entregues.** `processos.area` promovida a coluna (índice `user_id, area`),
  filtro no acervo que só lista as áreas existentes, badge no cabeçalho e `controle` no bloco
  "Onde tramita". Backfill: 48 Cível + 2 Criminal.
