---
status: concluido
atualizado: 2026-09-27
owner: OficialData
tags: [jurisprudencia, medicao, volume, custo, pgvector, embeddings]
---

# Jurisprudência — medição de 2026-09-25 a 2026-09-27

Spike descartável que dimensionou a [spec](README.md). Nada entrou no código. Os dados ficaram em
`/root/juris-medicao` no servidor (fora do repo) e o Postgres de teste foi um container
`pgvector/pgvector:pg16` limitado a 1 CPU e 3 GB.

## STJ — 2025 inteiro

Fonte: portal de dados abertos (CKAN, `dadosabertos.web.stj.jus.br`), sem robô.

| Dataset | Formato | Período |
|---|---|---|
| Íntegras de Decisões Terminativas e Acórdãos do DJ | par diário `metadadosAAAAMMDD.json` + `textosAAAAMMDD.zip`; junção por `SeqDocumento` | desde 2021-01-04 |
| Espelhos de acórdãos (10 órgãos) | JSON mensal + ZIP com a carga até 2022-05 | até 2026-08 |
| Precedentes qualificados | CSV (temas + processos) | tudo |

| Métrica | Valor |
|---|---|
| Documentos publicados | 705 287 |
| Com texto | 661 258 (6% sem texto no dataset) |
| Acórdãos | 187 600 com texto, ~14 mil caracteres em média |
| Monocráticas | 473 658 com texto, ~8,6 mil caracteres em média |
| Texto limpo | 6,7 GB (2,6 GB de acórdãos) |
| Tokens (`o200k_base`) | 3,71 caracteres/token → 1,8 bi no ano, 0,7 bi só acórdãos |
| Espelhos | 41 129 (seleção curada, ~22% dos acórdãos) |
| Duplicatas | 137 `seq` republicados — deduplicar por `seq` |

## Postgres (1 CPU, 3 GB)

- Carga das 661 mil decisões: 26 min · tabela 8,8 GB · índice GIN 544 MB (9 min).
- Full-text: 1–70 ms na maioria. **Termo comum** ("prisão preventiva ordem pública") com ordenação
  por `ts_rank_cd` sobre tudo que casa: **20 s a frio, 0,5 s a quente**.
- HNSW, 200 mil vetores `halfvec(1024)` aleatórios (pior caso): ~5,3 KB por trecho (tabela +
  índice), 20 vizinhos em 37–73 ms, build de 7 min em 1 CPU.
- ⚠️ `CREATE INDEX ... hnsw` paralelo estoura o `/dev/shm` de 64 MB do container: usar
  `max_parallel_maintenance_workers=0` ou `--shm-size` maior.

## Embeddings

| Opção | Resultado |
|---|---|
| Local, CPU, `intfloat/multilingual-e5-large` (fastembed/ONNX) | **0,17 trecho/s/CPU** → ~470 CPU-dias só para os acórdãos de 5 anos de STJ. Inviável sem GPU |
| OpenAI `text-embedding-3-small`, 1024 dimensões | 2 000 ementas = 933 132 tokens, 37 s, **US$ 0,019** |

Qualidade (2 000 acórdãos cíveis do STJ, só a ementa, 5 casos escritos como o advogado escreveria):
plano de saúde fora do rol 5/5 · atraso de imóvel 5/5 · seguro de vida e doença preexistente 2–3/5 ·
voo cancelado 2/5 (os dois primeiros exatos; amostra tinha poucos casos) · consignado não
contratado 2/5. Dois achados viraram desenho: muitos acórdãos do STJ **não julgam o mérito**
("Súmula 7") → campo `julgou_merito`; a ementa sozinha não distingue casos específicos → voto em
trechos no STJ/STF.

## Acesso por tribunal

| Tribunal | Acesso | Captcha | 2025 |
|---|---|---|---|
| STJ | dados abertos em lote | nenhum | 188 mil acórdãos + 474 mil monocráticas |
| TJSP | `esaj.tjsp.jus.br/cjsg/consultaCompleta.do` (lista com ementa, 20/página). Inteiro teor: `cjsg/getArquivo.do?cdAcordao=X&cdForo=0&casChecked=true` — PDF com camada de texto, **sem captcha nem login**, por `curl` | reCAPTCHA v3 na busca; o Chrome honesto do RPA passou 12/12 | **1 014 454** acórdãos de 2º grau |
| TJRS | API Solr aberta: `POST www.tjrs.jus.br/buscas/jurisprudencia/ajax.php` com `action=consultas_solr_ajax`, `metodo=buscar_resultados`, `parametros=<form serializado>`; o inteiro teor vem inline (`documento_text`, HTML em base64) | nenhum | 750 320 (642 mil TJ + 108 mil Turmas Recursais) |
| TJPR | `portal.tjpr.jus.br/jurisprudencia/publico/pesquisa.do?actionType=pesquisar`, `idsTipoDecisaoSelecionados=1` = acórdão | nenhum | 309 162 acórdãos |
| TJMG | `www5.tjmg.jus.br/jurisprudencia/pesquisaPalavrasEspelhoAcordao.do` | imagem de 5 dígitos, validada por DWR (`ValidacaoCaptchaAction.isCaptchaValid`) **uma vez por sessão**. Com a sessão validada, o formulário completo deu 500 — falta mapear | não medido |
| TJRJ | `www3.tjrj.jus.br/ejuris/ConsultarJurisprudencia.aspx` (ASP.NET) | reCAPTCHA v3; a busca exige texto e filtra só por ano | não medido |
| STF | — | — | não sondado |

Por mês: TJSP jan 65 995 · fev 95 552 · mar 90 910 · abr 84 486 · mai 93 228 · jun 91 216 · jul 95 547 ·
ago 95 803 · set 98 542 · out 99 714 · nov 72 700 · dez 30 761. TJRS jan 22 126 · fev 60 438 · mar 68 098 ·
abr 59 073 · mai 67 232 · jun 61 592 · jul 62 538 · ago 72 833 · set 73 845 · out 70 471 · nov 62 369 ·
dez 69 705. TJPR jan 3 392 · fev 32 531 · mar 32 441 · abr 27 019 · mai 28 038 · jun 27 640 · jul 28 968 ·
ago 28 003 · set 27 095 · out 27 819 · nov 21 778 · dez 24 438.

PDF do TJSP (3 amostras): 4–9 páginas, 340–460 KB, 3,7–18,9 mil caracteres. Guardar PDFs custaria
~385 GB/ano → decisão de guardar só o texto + `cdAcordao`.

**Descartado:** DJEN (`comunicaapi.pje.jus.br`) — no TJSP, 299 de 300 comunicações eram de 1º grau,
e a consulta trava em `count = 10000` por dia.

## LLM

### Bancada de análise (2026-09-27)

Tarefa real da indexação: dado o acórdão (12 mil caracteres), devolver `julgou_merito`, `resultado`,
teses e ramo em JSON estrito. Amostra: 30 acórdãos STJ 2025, 10 por `teor`. **Gabarito do resultado =
campo `teor` do próprio STJ** (Negando → desprovido/denegado, Não Conhecendo → não conhecido,
Concedendo → provido/concedido/parcial). `julgou_merito` e teses comparados com o `gpt-5.4`.

| Modelo | Resultado | Mérito = `gpt-5.4` | Teses (total) | US$/acórdão (standard) | Latência |
|---|---|---|---|---|---|
| `gpt-5-nano` | 29/30 | 25/30 | 63 | 0,00049 | 5,7 s |
| **`gpt-5.6-luna`** | **29/30** | **29/30** | **27** | **0,00070** | **1,5 s** |
| `gpt-5.4-nano` | 21/30 | 28/30 | 60 | 0,00089 | 1,7 s |
| `gpt-5-mini` | 29/30 | 30/30 | 77 | 0,00172 | 4,3 s |
| `gpt-5.4-mini` | 30/30 | 30/30 | 22 | 0,00299 | 1,5 s |
| `gpt-5.4` | 30/30 | — | 20 | 0,01019 | 2,0 s |
| `gpt-4o-mini` | 28/30 | 28/30 | 24 | 0,00049 | 0,8 s |

- O resultado é fácil (o dispositivo está escrito no acórdão). O que separa os modelos é o **mérito** e
  a **disciplina nas teses**: `gpt-5-nano` e `gpt-5-mini` geram 2–3× mais teses, com repetição.
- As teses do `gpt-5.6-luna` saíram praticamente com as mesmas palavras das do `gpt-5.4`.
- Nenhum modelo marcou "Não Conhecendo" como mérito (0/10 em todos).

**Escolha:** `gpt-5.6-luna` via Batch para a indexação (~US$ 0,00038 por acórdão → ~US$ 350 para 5 anos
de STJ). Para a etapa de seleção da pesquisa (interativa, onde qualidade pesa mais), testar
`gpt-5.6-luna` × `gpt-5.4-mini` na F2 — ~US$ 0,014 × ~US$ 0,06 por pesquisa.

### Preço de outros provedores (oficial, 2026-09-27) — qualidade NÃO medida

Custo estimado por acórdão com ~3 000 tokens de entrada e ~150 de saída, no modo mais barato de cada um:

| Provedor · modelo | In / out (US$/1 M) | Modo | US$/acórdão |
|---|---|---|---|
| OpenAI `gpt-5.6-luna` | 0,10 / 0,60 | Batch | 0,00039 |
| DeepSeek `deepseek-flash` | 0,15 / 0,60 | fora do pico (sem Batch) | 0,00054 |
| Google `gemini-3.5-flash-lite` | 0,15 / 1,25 | Batch | 0,00064 |
| Google `gemini-3.8-flash` | 0,375 / 1,875 (até 2026-12-31; dobra em 2027) | Batch | 0,00140 |
| Anthropic Claude Haiku 4.5 | 0,50 / 2,50 | Batch | 0,00190 |
| Anthropic Claude Sonnet 5 | 1,00 / 5,00 (+~30% tokens pelo tokenizador novo) | Batch | ~0,00490 |

Tokenizadores diferem entre provedores; os números acima usam a contagem da OpenAI, exceto o ajuste
declarado pela Anthropic. DeepSeek processa na China: para acórdão público serve, para a pergunta do
advogado (sigilo) não. Para medir qualidade dos outros é preciso chave de cada um — a bancada
(`/root/juris-medicao/bancada.py`) roda igual trocando o cliente.

## Projeção (5 anos)

- Medido: ~2,26 mi acórdãos/ano (STJ + TJSP + TJRS + TJPR). Estimado TJMG + TJRJ: 0,6–1,2 mi/ano.
  Total dos 7: **~3 mi/ano, ~15 mi em 5 anos**.
- Nacional (alvo "cobertura máxima"): **estimativa** de 50–60 mi decisões em 5 anos.
- Máquina para os 7: 16 vCPU, 64 GB RAM, 1 TB NVMe + B2. Cresce por disco depois.

## Armadilha paga durante a medição

🔴 **`/tmp` do host é tmpfs de 8 GB — é RAM do servidor de produção.** O download encheu o `/tmp` (3,3
GB) e a geração do TSV falhou por falta de espaço. Nada caiu, mas dado de medição vai para disco
(`/root/...`), nunca para `/tmp` nem para o scratchpad (que mora em `/tmp`).
