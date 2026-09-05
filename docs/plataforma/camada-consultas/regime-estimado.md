---
status: concluido
atualizado: 2026-07-12
owner: OficialData
tags: [plataforma, camada-consultas, regime-estimado]
---

# Regime tributário estimado (RFB não publica)

**Status: ✅ concluído (2026-07-12)** — código + backfill rodado em prod.

## Contexto

A RFB só publica a forma de tributação (Lucro Real/Presumido/Arbitrado) com atraso e por ano;
quem saiu do Simples recentemente fica sem regime publicado — o cadastro (minhareceita) devolvia
`regime_tributario = "Não informado"` (caso real: lote 232, participante 1787, exclusão do Simples
em 16/04/2025). Decisão do produto: **o sistema sempre exibe/assume um regime**, marcado como
estimado, nunca se passando por dado oficial.

## Como funciona

Cadeia de resolução do regime (ordem de autoridade):

1. **RFB direta** (`CadastroFonte::regimeTributario`): MEI > Simples > histórico de forma de tributação.
2. **RFB da matriz** (fallback para filial, `origem = 'matriz'`) — já existia.
3. **Estimado** (`app/Services/Consultas/RegimeEstimadoResolver.php`, novo) — quando segue
   "Não informado" após 1 e 2. Hook: `ProcessarConsultaJob::consultarFonte` (bloco cadastro).

Heurística do resolver (ordem):

1. Atividade obrigada ao Lucro Real (art. 14 Lei 9.718): CNAE divisão 64/65 ou natureza
   "Sociedade Anônima Aberta" → **Lucro Real**.
2. Vendas do participante ao usuário (EFD, entradas, 12m, dedup canônico `dedupParticipanteSql`)
   > R$ 78 mi (teto do Presumido) → **Lucro Real** (piso de faturamento comprovado).
3. Default → **Lucro Presumido** (base enriquecida com a data de exclusão do Simples).

Saída: `regime_tributario` + `regime_tributario_origem = 'estimado'` + nota `estimado — <base>`.

## Persistência (hierarquia de origem)

- Colunas novas `regime_tributario_origem` (varchar 20, nullable) em `participantes` e `clientes`
  (migrations existentes editadas + ALTER TABLE manual em prod; valores: null=RFB, `matriz`, `estimado`).
- `AtualizarFichaCadastralService::aplicarRegime` (regime saiu de VOLATEIS): **estimado nunca
  sobrescreve regime real** já persistido; regime real sempre vence e limpa origem/nota.

## Exibição (sempre marcada)

- `ResultadoDetalhePresenter`: valor vira "Lucro Presumido (estimado)" + hint com a base.
- `x-regime-tributario` (blade): sufixo "(estimado)" + rótulo curto "Estimado — RFB não publica".
- `consulta-lote.js formatRegimeTributario`: nota começando com `estimado` → 2 linhas + title.

## Backfill

- `php artisan regime:estimar-indefinidos [--dry-run]` — offline (ficha já tem natureza/CNAE/nota),
  só age em `regime_tributario = 'Não informado'` (nunca em ficha não consultada). Rodado em prod
  2026-07-12: 20 fichas.
- Resultados persistidos (`consulta_resultados.resultado_dados`) com "Não informado" também foram
  atualizados via tinker (25 resultados, incluindo lote 232).

## Testes

`tests/Feature/Consultas/RegimeEstimadoTest.php` (10 testes: heurística, aplicar, hierarquia na
ficha). Ajustados por mudança de contrato: `RoteamentoConsultaTest` e `RegimeMatrizTest` (consulta
nunca mais devolve "Não informado" — devolve estimado marcado).

## Decisões

- Estimativa exige consulta cadastral prévia — participante nunca consultado (regime null) não é
  estimado (sem cadastro não dá nem pra saber se é Simples).
- Só CNAE 64/65 na regra de obrigatoriedade (conservador; 66 tem exceções).
- Edição manual do regime pelo usuário (origem 'manual' vencendo estimado): fora do escopo, avaliar
  se houver demanda.
