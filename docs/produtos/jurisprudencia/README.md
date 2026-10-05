---
status: em-andamento
atualizado: 2026-09-27
owner: OficialData
tags: [jurisprudencia, ia, advocacia, busca-semantica, pgvector, openai, rpa]
---

# Jurisprudência com IA — spec

O advogado descreve o caso, envia a peça ou filtra, e recebe **acórdãos reais para citar**, cada um
com citação pronta, link de origem e o porquê de servir — favoráveis e contrários.

**Regra que organiza tudo:** a IA só cita o que está na base, e a citação é conferida contra o banco
sem IA. LLM solto inventa acórdão; aqui ele, no pior caso, escolhe mal entre acórdãos que existem.

Medição que sustenta os números desta spec: [`medicao-2026-09.md`](medicao-2026-09.md).

## Decisões (brainstorming de 2026-09-25 a 2026-09-27)

| Tema | Decisão |
|---|---|
| Usos | **A** fundamentar peça (primeiro) → **B** prever resultado → **C** jurimetria no acervo monitorado. Mesma base para os três |
| Entrada | 3 portas na mesma tela, o advogado escolhe: descrever o caso · enviar a peça · buscar com filtros |
| Cobertura | **Máxima** como alvo. Fase inicial: STJ, STF, TJSP, TJRJ, TJMG, TJRS, TJPR, últimos 5 anos. Expansão por família de sistema e para trás no tempo |
| Coleta dos TJs | Robô com navegador real onde há captcha (decisão do usuário, ciente do risco de bloqueio e de termos de uso) |
| Preço | Grátis no começo, com **teto de custo por conta** e custo medido por pesquisa desde o dia 1 |
| Peça enviada | **Nunca é gravada** — nem ela, nem as teses extraídas dela |
| Texto livre | **É gravado**, com controles: só o autor vê, apagar a qualquer momento, retenção de 12 meses |
| LLM | GPT (OpenAI). Indexação: `gpt-5.6-luna` via Batch (bancada de 2026-09-27: iguala o `gpt-5.4` a 1/15 do custo). Seleção da pesquisa: `gpt-5.6-luna` × `gpt-5.4-mini`, decidir na F2 |
| Embeddings | OpenAI `text-embedding-3-small`, 1024 dimensões, via Batch API. Modelo local em CPU foi medido e é inviável |
| Infra | **Nó dedicado** com Postgres 16 + pgvector (banco `juris`). A VPS de produção não comporta. Bruto no bucket Backblaze B2 |
| Plano B do motor | OpenSearch, só se a medição reprovar o pgvector. A coleta não muda |

## Arquitetura

Cinco peças, cada uma com um propósito:

```
[1 Coleta] → [2 Indexação] → [3 Motor de busca] → [4 IA] → [5 Produto]
  nó juris      nó juris         nó juris            Laravel    Laravel
```

- **1–3 moram no nó dedicado** (Postgres `juris` + coletor + indexador, em Node, reaproveitando do
  RPA o navegador honesto, a fila e o log). **4–5 moram na OficialData** e falam com o nó por HTTP
  com token. Nó fora do ar → a tela diz "indisponível"; o resto da OficialData segue de pé.
- A OficialData **não coleta nada**. É o padrão de hoje: o Laravel orquestra, o RPA opera o navegador.

## Modelo de dados

### Banco `juris` (nó)

```
decisoes            PARTITION BY LIST (tribunal) — tribunal novo é partição nova
  id, tribunal, id_origem          UNIQUE (tribunal, id_origem)
  tipo                             acordao | monocratica
  numero_cnj                       20 dígitos normalizados — ponte com o acervo (uso C)
  classe, orgao_julgador, relator
  data_julgamento, data_publicacao
  ementa, inteiro_teor             texto extraído; o PDF NÃO é guardado
  url_origem
  hash_conteudo, versao_parser     recoleta idempotente
  coletado_em

analises            1:1 com decisoes, gerada pelo GPT
  decisao_id, julgou_merito, resultado (provido|desprovido|parcial|nao_conhecido|concedido|denegado)
  teses jsonb [{tese, a_favor_de}], ramo, temas[]
  leis_citadas jsonb, precedentes_citados jsonb
  modelo, versao

trechos             unidade da busca
  decisao_id, ordem, tipo (ementa|voto), texto, tsv
  embedding halfvec(1024), modelo_embedding

coletas             prova de completude
  tribunal, janela_de, janela_ate, modo (diario|retroativo)
  total_no_portal, total_gravado, status, erro
```

`id_origem` por fonte: `seq` (STJ, `SeqDocumento`), `cdAcordao` (TJSP), `cod_ementa` (TJRS).

### OficialData (Laravel)

```
pesquisas_juris      user_id (ATOR), account_id, modo (texto|peca|filtros), texto_livre (NULL no modo peca),
                     filtros jsonb, custo_usd, tokens, status, criado_em, expira_em (+12 meses)
pesquisa_resultados  pesquisa_id, decisao_id (do juris), tese, posicao, score, favoravel, justificativa
```

- `texto_livre` é visível **só para o ator que pesquisou**. O dono da conta vê custo, não conteúdo.
- Toda citação exibida sai de `pesquisa_resultados.decisao_id` → `decisoes`. Nunca de texto solto.
- Tabelas novas entram em `docs/plataforma/schema.md` no mesmo commit da migration.

## Coleta

Um adaptador por fonte, contrato único:

```
totalNoPortal(janela) → número
listar(janela)        → itens (id_origem, metadados, ementa quando vier)
baixarTeor(item)      → texto
```

- **Diário:** o dia anterior + reconferência dos últimos 7 (tribunal publica atrasado).
- **Retroativo:** mês a mês para trás, retomável pela tabela `coletas`. Crescer em anos = rodar mais
  para trás; nenhum código novo.
- **Completude:** `total_no_portal` × `total_gravado`. Divergência acima do limite → a janela volta
  para a fila.
- **Navegador só onde é obrigatório** (listagem TJSP, TJMG, TJRJ). O resto é HTTP simples.
- **Ritmo por tribunal**, com pausa automática e alerta em sinal de bloqueio.
- **Bruto no B2**, compactado, chave `tribunal/ano/mes/id` — reprocessar sem voltar ao tribunal e
  provar a origem se o link morrer.

Ordem de entrada: **STJ → TJRS → TJPR → TJSP → TJMG → TJRJ → STF**. Depois, por família de sistema
(e-SAJ, eproc, PJe cobrem blocos de tribunais), TRFs, TST/TRTs e Turmas Recursais.

Como cada fonte se acessa hoje está em [`medicao-2026-09.md`](medicao-2026-09.md#acesso-por-tribunal).

## Indexação

Quatro estágios idempotentes, cada um com versão:

1. **Normalizar** — separa ementa de voto, normaliza CNJ, deduplica por hash (o STJ republica: 137
   duplicatas em 2025).
2. **Analisar (GPT)** — `julgou_merito`, `resultado`, teses. **É o maior custo recorrente.**
   **STJ/STF: tudo. TJs: sob demanda** — só a decisão que aparece como candidata numa pesquisa, e
   fica guardada (nunca paga duas vezes). Aceito: a primeira pesquisa de um tema novo fica alguns
   segundos mais lenta.
3. **Embeddings** — Batch API. **STJ/STF: ementa + voto em trechos. TJs: só a ementa**; o voto entra
   sob demanda. É o que mantém o volume nacional viável.
4. **Publicar** — a decisão aparece na busca depois de 1 e 3. A análise completa quando chegar.

Trocar prompt ou modelo = rodar de novo só o estágio afetado.

## Motor de busca

API interna do nó, `POST /buscar` (texto + filtros → decisões). Não conhece a IA.

1. **Vetor:** 200 trechos mais próximos (pgvector 0.8 filtra durante a busca).
2. **Full-text:** 200 melhores (`websearch_to_tsquery('portuguese')`) — pega lei, súmula, termo exato.
3. **Fusão por posição (RRF)** — as notas das duas buscas não são comparáveis; a ordem é.
4. **Agrupa por decisão**, com o trecho que mais casou em destaque.

- Filtro padrão **`julgou_merito = true`** (esconde "Súmula 7"), com opção de desligar.
- O full-text **nunca ordena a base inteira**, só a lista de candidatos — é o que evita os 20 s
  medidos com termo comum.
- **Meta: p95 < 1 s** no motor.
- Sem texto (modo filtros), ordena por data.

**Base de avaliação:** o dataset *Precedentes qualificados* do STJ liga cada Tema Repetitivo aos
processos julgados nele — centenas de pares "pergunta = tese, resposta certa = processos" sem
anotação manual. Métrica: acertos entre os 10 primeiros. Não pode cair entre versões.

## IA

1. **Entender** — GPT extrai de 1 a 5 teses pesquisáveis + filtros implícitos. A peça é tratada por
   tese.
2. **Buscar** — cada tese vira chamada ao motor, como pergunta e como palavras-chave.
3. **Selecionar** — GPT recebe ~30 candidatos por tese (ementa, trecho, análise) e escolhe os que
   servem, com o porquê e se é favorável ou contrário ao cliente.
4. **Verificar, sem IA:**
   - só aceita `decisao_id` que estava entre os candidatos recebidos;
   - aspa citada tem de existir **literalmente** no inteiro teor, senão vira paráfrase marcada;
   - número, relator, data, órgão e link vêm **do banco**, nunca do texto do GPT.

Resposta: por tese, favoráveis e contrários, citação pronta e 1–2 linhas de porquê, com um resumo do
entendimento dominante no topo, sustentado pelas citações abaixo.

Custo: 3 a 8 chamadas por pesquisa, gravadas em `pesquisas_juris`. O **teto por conta é conferido
antes de começar** — pesquisa não roda pela metade.

## Produto

- Item **Jurisprudência** na seção DIREITO da sidebar + entrada no `PaletteRegistry` (Ctrl+K).
  Rota `/app/jurisprudencia`.
- 3 abas: *Descrever o caso* · *Enviar peça* · *Buscar com filtros*.
- Andamento por SSE no padrão de progresso existente (pesquisa leva de 10 a 30 s).
- Card por acórdão: citação pronta, **copiar citação**, link de origem, ementa ao expandir. Design
  system DANFE (badge em hex inline).
- Histórico próprio, com apagar e retenção de 12 meses.
- **Peça lida em memória; o arquivo temporário é apagado no fim da requisição**, nunca no disco `local`.
- Teto por conta em `config/juris.php`.
- Na F2 o gate é só admin, no padrão de janela fechada da `/app/bens`.

## Fases

Cada fase tem plano de implementação próprio.

| Fase | Entrega | Quem vê | Status |
|---|---|---|---|
| **F0** | Nó dedicado + pgvector + bucket B2 + API de busca vazia | ninguém | concluido — nó na Hetzner (arm64) por túnel; B2 pendente (aguarda chaves) ([plano](plano-f0.md)) |
| **F1** | STJ completo: coleta, indexação, motor, base de avaliação | ninguém | pendente |
| **F2** | IA + tela | só admin | pendente |
| **F3** | TJRS, TJPR, TJSP | abre para advocacia | pendente |
| **F4** | TJMG, TJRJ, STF | | pendente |
| **F5+** | expansão por família de sistema, usos B e C | | pendente |

## Testes

- **Verificação de citação** (o mais crítico): ID fora dos candidatos, aspa inexistente e número
  vindo do GPT têm de ser barrados.
- **Laravel (Pest):** cliente do nó e OpenAI falsos; teto por conta; apagar histórico; a peça nunca é
  gravada.
- **Adaptadores (Node):** fixtures com respostas reais de STJ, TJSP, TJRS e TJPR.
- **Qualidade:** base dos Temas do STJ, acertos@10.

## Retomar daqui (estado em 2026-09-27)

**Feito:** spec e medição aprovadas; F0 entregue e revisada (nó `juris` na Hetzner, túnel da VPS BR,
`php artisan juris:saude` = ok). Bancada de LLM: `gpt-5.6-luna` na indexação.

**Próximo passo: plano da F1** (coleta + indexação + motor do STJ). Ainda NÃO escrito.

**Decisões em aberto, antes ou durante o plano da F1:**
1. **Disco.** A Hetzner tem 75 GB; a F1 com voto vetorizado pede ~150–180 GB. Recomendação dada:
   anexar um Volume Hetzner de 250 GB (ou 200 GB) para o banco, e o B2 só para bruto e backups. O
   usuário ia criar o volume; **conferir se existe** (`lsblk` na Hetzner) e montar o banco nele antes
   de qualquer carga.
2. **Particionar `trechos` por tribunal?** Decidir antes da carga (reparticionar depois é caro).
3. **RAM:** o HNSW do STJ com voto (~36 GB) não cabe nos 7,7 GB; a busca vai ler do disco. Medir a
   latência na F1; saídas: mais RAM ou menos dimensões.
4. **Chaves do B2:** pendentes com o usuário. A interface `{ guardar, ler }` já existe (`armazem-bruto.js`).

**Pendências da revisão final da F0, a resolver no começo da F1** (graves para a F1, inofensivas hoje):
- Usar role de aplicação **sem superusuário** e rede Docker própria (`juris-internal`) no lugar de `postgres-internal`.
- `schema.sql` "idempotente" só acrescenta: CHECK ou tipo alterado não chega ao banco existente → constraints nomeadas + `ALTER`, ou tabela `schema_versao`.
- `aplicarSchema` no boot com `SET lock_timeout='5s'` (`CREATE INDEX IF NOT EXISTS` espera escritor).
- Partição não herda identity: gravar sempre via `decisoes`, nunca `decisoes_<tribunal>`.
- `init: true` + tratamento de SIGTERM; gravar o `.gz` em arquivo temporário e renomear.
- `/saude` com `ok` derivado de banco + pgvector + schema + partições.
- `validarBusca`: `null` em `de`/`ate`, data impossível (`2024-02-31`), recusar chave desconhecida.
- Teste do timeout de conexão de 3 s (host inalcançável) e regex de slug triplicado.

**Operar o nó:** `ssh -i /root/.ssh/juris_hetzner root@178.104.14.138` (só chave), código em `/opt/juris`,
`docker compose ps` lá. Túnel na VPS BR: `systemctl status juris-tunel`. Medição descartável em
`/root/juris-medicao` (VPS BR; inclui `bancada.py` para comparar LLMs).

## Riscos abertos

- **Bloqueio de IP / termos de uso** nos portais com captcha (TJSP, TJMG, TJRJ). Mitigação: ritmo por
  tribunal, pausa automática, coleta só no nó dedicado — nunca na VPS de produção.
- **Custo da análise por GPT:** preços conferidos e bancada feita em 2026-09-27 (`gpt-5.6-luna`, ~US$ 350
  para 5 anos de STJ via Batch). Outros provedores têm só preço, sem qualidade medida.
- **Volume nacional** (~50–60 milhões de decisões em 5 anos) é **estimativa**, não medida. TJMG e TJRJ
  ficaram sem contagem.
- **STF** não foi sondado.

## Log

- 2026-09-27 — Spec escrita a partir do brainstorming e da medição de STJ, TJSP, TJRS e TJPR.
- 2026-09-27 — Preços de LLM conferidos (OpenAI, Anthropic, Google, DeepSeek) e bancada de 7 modelos OpenAI: `gpt-5.6-luna` escolhido para a indexação.
- 2026-09-27 — F0 no ar provisoriamente na VPS: banco `juris` (pgvector 0.8.6, 7 partições), API `/vivo` `/saude` `/buscar` (vazio), cliente Laravel + `juris:saude`. Código em `docker/juris/`. Plano: [plano-f0.md](plano-f0.md).
- 2026-09-27 — Revisão final da F0: corrigidos pool sem ouvinte de erro (derrubava o processo), volume do bruto sem escrita, 4xx tratado como pedido inválido no cliente e guarda do banco de teste enganável pela URL. Imagem `oficialdata-juris:0.1.1`.
- 2026-09-27 — Nó movido para a máquina dedicada (Hetzner 178.104.14.138, arm64, 4 vCPU, 7,7 GB, 75 GB): API só em localhost, túnel `juris-tunel.service` da VPS BR (usuário restrito `tunel`), `JURIS_BASE_URL=http://172.18.0.1:18080`. Nó provisório da VPS BR desligado. ⚠️ 75 GB não comportam STJ com voto (~85 GB): decidir disco no plano da F1.
