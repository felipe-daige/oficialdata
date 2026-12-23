---
status: concluido
atualizado: 2026-12-21
owner: OficialData
tags: [produtos, score-risco, design]
---

# Score de Risco por eixos — desenho aprovado (13/11/2026)

O "Score Fiscal" vira **Score de Risco** e serve as três verticais (advogado → imobiliária →
contador). Desenho **B** escolhido pelo Felipe em 13/11/2026, com **2 eixos cobertos** para o selo
verde.

## Por que

`RiskScoreService` ponderava só 5 categorias fiscais (situação, CND Federal, CND Estadual, FGTS,
CNDT) por **média ponderada**. Caso que expôs: lote 997 (Transportes Bem Vindo, CNPJ
04.648.053/0001-74) saiu **0 · Baixo Risco** em selo verde na capa do dossiê, com 113 protestos
(R$ 650.667,58), 13 negativações em bureau (R$ 4.931.710,24), 79 processos, CEAT e MPF positivas e
"EM RECUPERACAO JUDICIAL" na razão social. Mesmo lendo tudo, a média diluiria o adverso entre as
fontes limpas.

## Regras

1. **Sinal por fonte.** Cada chave de `resultado_dados` vira no máximo um `Sinal`
   `{fonte, eixo, gravidade, motivo, valor?, quantidade?, data?}`.
   Gravidades: `limpo` · `moderado` · `grave` · `critico` · `a_favor` · `sem_resposta`
   (INDETERMINADO, falha). Fonte sem veredito (`App\Support\FonteSemVeredito`) e fonte fora dos
   eixos **não geram sinal**.
2. **Eixos:** `cadastral` · `fiscal` · `judicial` · `credito` · `integridade` · `ambiental`.
   Imóvel fica para a fase 2 (geosampa, ônus de matrícula).
3. **Não consultada não é limpa.** Eixo sem sinal avaliado = `nao_consultado`; nunca entra como 0.
   `sem_resposta` aparece na cobertura e não conta como avaliado.
4. **Pior sinal domina, nunca média.** Nota do eixo = pontos da pior gravidade + 2 por sinal adverso
   extra, até +10 (moderado 40→50, grave 70→80, crítico 90→100; limpo 0). Classificação do eixo:
   limpo → `baixo`, moderado → `medio`, grave → `alto`, crítico → `critico`.
5. **Global = pior eixo** (classificação e nota). Sem nenhum adverso:
   - `baixo` (selo verde "Baixo Risco") só com **≥ 2 eixos cobertos, sem contar o cadastral**
     (é gratuito e sempre presente; contá-lo reduziria a regra a 1 eixo);
   - senão `inconclusivo`, exibido "**Sem apontamentos no que foi consultado**";
   - nada avaliado → `nao_avaliado`.
   Um sinal adverso vale com qualquer cobertura.
6. **Cobertura por eixo:** cadastral = situação avaliada; fiscal = CND Federal + mais 1 do eixo
   (CPF: só a CND Federal); demais = ≥ 1 sinal avaliado.
7. **BCB** (`bcb_valores_receber` com valores) = `a_favor`: mostrado como achado a favor, não soma
   nem subtrai risco.
8. **Vertical é lente, não peso.** A visão é do ator e troca por AJAX; o veredito persistido não
   depende dela. A visão só ordena os eixos na tela/PDF (advogado: judicial, crédito, integridade…;
   imobiliária: crédito, judicial…; contador: fiscal, cadastral…).
9. **CPF entra.** Cadastral do CPF = `cadastro_pf.situacao_cadastral`; resto igual ao CNPJ.
   `RiscoCreditoCpfService` deixa de ser usado.
10. **Data do sinal.** Eixo guarda a data mais antiga dos sinais; mais de 90 dias aparece
    "desatualizado" — o sinal adverso segue contando.

## Gravidade por fonte (calibração inicial)

| Fonte | Regra |
|---|---|
| Situação CNPJ | ATIVA limpo · SUSPENSA grave · INAPTA/BAIXADA/NULA crítico |
| `cadastro_pf` | REGULAR limpo · SUSPENSA/PENDENTE grave · CANCELADA/NULA/TITULAR FALECIDO crítico |
| Razão social com RECUPERAÇÃO JUDICIAL / MASSA FALIDA / EM LIQUIDAÇÃO | judicial crítico |
| CND Federal, CND Estadual positivas | fiscal grave |
| CRF FGTS, CNDT positivas | fiscal moderado |
| PGFN, CADIN, dívida ativa, MTE débitos | fiscal grave (≥ R$ 500 mil crítico) |
| Protestos (`protestos`, `sefaz_mg_protesto` e os históricos de `cenprot_sp_protestos` e `protestos_resumo`) | crédito: ≥ R$ 500 mil ou ≥ 50 títulos crítico · ≥ R$ 50 mil ou ≥ 5 grave · senão moderado |
| Bureau (`credito_score_pj`/`_pf`) com negativação | crédito: ≥ R$ 1 mi ou ≥ 20 crítico · ≥ R$ 50 mil ou ≥ 5 grave · senão moderado. A nota do bureau não entra |
| Pesquisa processual | judicial: classe de falência/RJ/insolvência crítico · execução/penal ativa no polo passivo grave · qualquer processo moderado |
| Certidão judicial positiva | judicial: falência crítico · criminal/antecedentes/execução penal grave · demais moderado |
| `falencias` positiva | judicial crítico |
| Integridade positiva (CEIS, CNEP, OFAC, mandado de prisão, trabalho escravo…) | crítico (`icij_offshore_leaks` moderado) |
| Ambiental positiva | moderado (`ibama_embargos` grave) |

## Persistência

`participante_scores` (já polimórfico: `participante_id` ou `cliente_id`) ganha `eixos jsonb`,
`cobertura jsonb` e `metodologia_versao smallint` — edição da migration
`2026_01_28_000001_create_participante_scores_table.php` + `ALTER` em prod. `score_total` e
`classificacao` passam a ser o global. `score_cnd_*`, `score_fgts` e `score_trabalhista` continuam
gravados (alertas e cruzamentos do BI os leem). As linhas são **recalculadas** por `score:backfill`
a partir de `consulta_resultados` (sem consulta paga); `--dry-run` relata as transições antes.

## Nome

"Score Fiscal" → "Score de Risco" na interface, PDF, XLSX, e-mail e docs. Rota
`/app/score-fiscal` → `/app/score-risco` com redirect 301 das antigas; nomes `app.risk.*` ficam.

## Decisões tomadas na execução (13/11/2026)

- Eixo consultado sem apontamento lê **"Sem apontamentos"**, não "Baixo Risco" — o selo verde é só do
  global, e num dossiê crítico um "Baixo Risco" parcial confundia.
- Motivos curtos citam primeiro o principal de cada eixo adverso (`motivosOrdenados()`).
- O motivo nunca carrega o nome do fornecedor ("CND Estadual — InfoSimples" vira "CND Estadual").
- Linha persistida sem `eixos` (anterior ao recálculo) aparece "Não consultado", sem inventar motivo.
- Dossiê de CPF segue sem o bloco de fontes (`consulta.aplicavel = false`); o score aparece. Em aberto.

## Fase 2 — eixo Imóvel (13/11/2026)

Risco da TRANSAÇÃO sobre o bem, ao lado do risco da pessoa (imobiliária). Entra no pior eixo e
conta para o selo como qualquer outro eixo. Ordem na lente: imobiliária crédito → judicial →
**imóvel**; advogado depois de integridade; contador perto do fim.

| Fonte | Regra |
|---|---|
| Leitura da matrícula por IA (`matricula_leituras`, só `concluida`) | ônus vigente: penhora, indisponibilidade, arresto, sequestro, ação averbada, compromisso registrado = crítico · hipoteca, alienação fiduciária = alto · demais = médio · sem ônus vigente = limpo |
| GeoSampa (flag de cada fonte) | tombado, desapropriação, área contaminada, melhoramento viário = alto · área envoltória, geotécnico, imóvel notificado, TCA, vegetação significativa = médio · origem fora (`status_consulta` ≠ SUCESSO/NAO_ENCONTRADO) = sem resposta · metrô/CPTM não é risco |
| CND de obra positiva | médio |
| CETESB áreas contaminadas (por nome) | eixo **ambiental**, alto |
| CAR | **fora**: o próprio docblock da fonte proíbe inventar veredito sobre o cadastro ambiental |

Como a leitura entra: a leitura acontece depois do lote, então `LeituraMatriculaService::processar`
chama `RiskScoreService::aplicarLeituraMatricula()` ao concluir (best-effort), gravando a chave
`leitura_matricula` em `dados_consultados`. `ConsultaResultado::calcularScore()` e `score:backfill`
anexam a leitura do resultado por `comLeituraMatricula()`. Leitura pendente, ilegível ou que falhou
não entra — matrícula não lida não é matrícula limpa.
