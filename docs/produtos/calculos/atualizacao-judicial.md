---
status: concluido
atualizado: 2026-10-27
owner: OficialData
tags: [produtos, calculos, atualizacao-judicial]
---

# Atualização de Débito Judicial

> **Contrato vigente em 27/10/2026:** editor anterior removido (view, JS e inicializador SPA). Criação sempre em etapas; cálculos do assistente reabrem nele mesmo com `?avancado=1`. Memórias importadas sem respostas preservam leitura/PDF/Excel. Descrições abaixo da entrega histórica do modo avançado foram superadas por essa retirada. Ver [percurso pelo processo](README.md#cálculos-vinculados-ao-processo--27102026).


- [x] 2026-10-09 — Identificação ampliada fora da grade e separada dos valores; revisão e validação no [README](README.md#downloads-e-juntada--2026-10-09).

- [x] 2026-10-09 — PDF tabular de juntada com identificação compacta, apuração e honorários unidos e escala de fonte aprovada na referência Jusfy; contrato e medições no [README](README.md#downloads-e-juntada--2026-10-09).

> Uma das calculadoras da área **Cálculos**. Convenções compartilhadas, listagem única e o
> checklist para adicionar uma calculadora nova estão em [README.md](README.md).
> Calculadora irmã: [Cálculo de Custo de Processo](custo-processo.md) — as duas são
> **independentes** e nenhum total cruza de uma para a outra.

Responde a **quanto vale hoje um valor que é de outra data**: correção monetária, juros de mora,
multa e honorários, com memória de cálculo auditável.

Portado do jusdock (jusdock.com.br), onde se chamava "Cálculo Judicial / calculadora de
honorários". Os dois nomes eram imprecisos — honorários são o último passo, calculado *sobre* o
resultado —, e o rename para "Atualização de Débito Judicial" (2026-07-31) fechou essa lacuna e
liberou o nome "Honorários" para a calculadora que ainda vai existir. Fluxo real:

1. Lista de **lançamentos** (débito, crédito, custas, despesas), cada um com valor e data.
2. Escolha de um **regime de correção** — Taxa Legal, Tema 810, SELIC pura, ou Personalizado
   com fases na timeline. Cada regime aplica um índice econômico + juros de mora.
3. `MotorAtualizacaoJudicial` corrige cada lançamento até a data-alvo, soma débitos − créditos =
   principal atualizado, aplica multa opcional.
4. Sobre o principal (+ multa, se configurado): **honorários sucumbenciais** e **contratados**,
   cada um percentual OU fixo, independentes entre si.
5. Exporta memória de cálculo em PDF e Excel.

Origem: branch `export/calculadora-judicial-fiscaldock` do repo jusdock, com o guia
`MIGRACAO-FISCALDOCK.md`. O recorte era material de referência e foi descartado após a fase 1 —
o que sobreviveu está aqui e no código.

- [x] 2026-10-09 — PDF simples discrimina os valores nominais de cada lançamento (descrição, tipo e data base), preservando os totais calculados. Export mostra modal/spinner com bloqueio de repetição; contrato e validação no [README](README.md#downloads-e-juntada--2026-10-09).

## Estado

| Fase | Escopo | Status |
|---|---|---|
| 1 | Core de cálculo + índices + testes | ✅ **Concluída 2026-07-28** — 42 testes / 106 asserções |
| 2 | Models, migrations, controller, rotas | ✅ **Concluída 2026-07-28** |
| 3 | UI Blade (DANFE) + prévia ao vivo + sidebar | ✅ **Concluída 2026-07-28** |
| 4 | Exports PDF (dompdf) e Excel (openspout) | ✅ **Concluída 2026-07-28** |

Suíte do módulo: **61 testes / 154 asserções**, idempotente em rodadas repetidas.

```bash
docker exec oficialdata-app-test-1 sh -c './vendor/bin/pest tests/Unit/Correcao tests/Feature/Correcao'
```

## Rotas

Prefixo `/app/atualizacao-judicial`, nomes `app.atualizacao-judicial.*`. **Sem gate de entitlement e
sem débito de saldo** — não há provedor pago envolvido (IPEADATA e BCB são gratuitos, e as séries
ficam cacheadas 24h + fallback em banco).

| Método | Caminho | Nome |
|---|---|---|
| GET | `/app/atualizacao-judicial` | Redirect 302 para `/app/calculos?tipo=atualizacao` |
| GET | `/app/atualizacao-judicial/novo` | `create` |
| POST | `/app/atualizacao-judicial` | `store` |
| GET/PUT/DELETE | `/app/atualizacao-judicial/{calculo}` | `show` / `update` / `destroy` |
| POST | `/app/atualizacao-judicial/previa` | `previa` — recálculo ao vivo, não persiste |
| POST | `/app/atualizacao-judicial/exportar/{pdf,excel}` | `exportar.*` |

⚠️ As rotas literais (`novo`, `previa`, `exportar/*`) são declaradas **antes** de `/{calculo}`.
Invertendo a ordem, `whereNumber` devolve 404 em `/novo`. Cravado em teste.

⚠️ Rota nova referenciada na sidebar exige `php artisan route:cache` em **app, worker e
scheduler** — sem isso a área logada inteira cai em 500.

## Visão da navegação (contador × advogado)

A seção CONTENCIOSO deixou de ser gated direto por `users.persona` e passou a depender de uma
**visão** que o usuário troca no menu do rodapé da sidebar.

- Guardada em `users.dashboard_prefs['visao']` — a coluna jsonb já existia, então **não houve
  migration nem ALTER em `users`**. `salvarPrefs` usa `array_replace_recursive`, então as duas
  preferências convivem sem uma apagar a outra.
- Default derivado da persona: quem já usa o produto não vê diferença.
- Preferência do **ator**, não do owner (`AccountContext::actor()`). Dentro de `/app` o
  `ResolveAccountContext` troca `auth()->user()` pelo owner — por isso a sidebar lê
  `$actorUser ?? auth()->user()`, senão a escolha de um colaborador sumiria ou vazaria.
- **A visão de advogado é superconjunto da de contador**: acrescenta CONTENCIOSO e não esconde
  nada. É por isso que serve como visão de demonstração — mostra o produto inteiro. Não existe
  uma terceira visão "completa" porque ela seria idêntica à de advogado.
- Único ajuste recíproco: na visão de advogado, o item "Consulta" some de CONSULTAS, porque
  CONTENCIOSO já leva ao mesmo `/app/consultas`. Sem isso o mesmo destino apareceria duas
  vezes no menu.
- Continua sendo **empacotamento, nunca permissão**: todas as rotas seguem acessíveis por URL nas
  duas visões, igual à regra que já valia para `PERSONAS` (`User.php`).

## Fase 1 — o que entrou

Todo `app/Services/Correcao/` veio **byte a byte** do export (é código financeiro; retranscrever
convida a erro de dígito). Só três edições deliberadas: `User-Agent` do `BcbClient`, e dois
docblocks do `PresetSentenca` que citavam "prop Inertia" — stack que não existe aqui.

```
app/Services/Correcao/
  MotorAtualizacaoJudicial.php      motor: aplica regime, soma, multa, honorários
  CorrecaoMonetaria.php         aplica fator de correção entre duas datas
  JurosMora.php                 juros simples (pro rata die) e compostos
  PresetSentenca.php            presets 'particular' / 'fazenda' com os marcos legais
  RepositorioIndices.php        cache 24h → client → fallback em banco
  BcbClient.php                 fonte: poupança, TR, CDI, TJLP
  CatalogoIndices.php           sigla, nome, publicador e origem de cada índice (rótulos + citação)
  SidraClient.php               fonte primária do IPCA (IBGE/SIDRA, t.1737 v.2266)
  IpeadataClient.php            fonte: INPC, IGP-M, IGP-DI, INCC, IPCA-E, SELIC + reserva do IPCA
  IndiceIndisponivelException.php
  Regime/{Fase,RegimeCalculo,RegimeFactory,RegimeTaxaLegal,
          RegimeTema810,RegimeSelicPura,RegimePersonalizado}.php
app/Models/IndiceEconomicoCache.php
database/migrations/2026_07_28_000001_create_indices_economicos_cache_table.php
tests/Unit/Correcao/*        (12 testes)  ·  tests/Feature/Correcao/*  (30 testes)
```

## Decisões de adaptação (os 3 acoplamentos do guia)

### Multi-tenancy — `PertenceAoTenant` descartado

O jusdock usa um trait com global scope fail-closed por `tenant_id`. **Não tem equivalente aqui e
não deve ser trazido.** A OficialData não tem `tenant_id` nem um único `addGlobalScope` em
`app/Models/`: a tenant key é `users.id`, filtrada **à mão** em cada query, com
`ResolveAccountContext` fazendo a ponte (`Auth::setUser($owner)` dentro de `/app` não-pessoal).

Na fase 2, as tabelas do módulo levam `user_id` + `where('user_id', ...)` explícito, igual aos
demais models. Um scope fail-closed mal adaptado tanto vaza entre contas quanto trava o cálculo
pra todo mundo — o guia avisa certo.

`indices_economicos_cache` **não é per-tenant de propósito**: é cache de série pública (IPCA,
SELIC…), igual para todo mundo. Escopo por usuário ali só multiplicaria chamada externa.

**Refresh agendado (2026-10-02):** `indices:atualizar` roda às 07h e 13h e busca todas as séries
do `CatalogoIndices` direto na fonte (`RepositorioIndices::atualizar()`, sem cache nem disjuntor).
Antes a série só andava quando alguém abria um cálculo daquele índice: IGP-M e IPCA-E ficaram em
08/2026 com setembro já publicado. Mês que a origem ainda não divulgou (IPCA/INPC sai do IBGE por
volta do dia 10 do mês seguinte; IGP-DI/INCC da FGV idem) continua defasado — o cálculo usa o
último disponível e marca `defasado`.

### Vínculo com "Processo" — vira `cliente_id`

`CalculoAtualizacao.processo_id` apontava para `App\Models\Processo`, que não existe aqui. Decidido
em 2026-07-28: **`cliente_id` nullable → `clientes`**. O vertical advocacia já gira em torno de
Cliente/Participante, e um cálculo judicial pertence naturalmente a um cliente. `numero_processo`
(texto livre, já é coluna própria) segue guardando o número do processo, sem exigir model. Cálculo
avulso continua possível — o vínculo é opcional em todo o código.

### Fonte dos índices — greenfield, e paga dívida existente

Não havia **nada** de correção monetária no fiscaldock antes disto: zero SELIC/IPCA/IGP-M em
`app/`, `config/`, `database/`. O único vestígio era `ExposicaoFiscalService.php:10` —
*"Selic acumulada = fase 2 (exige tabela Selic mensal)"*, nunca feita. `RepositorioIndices` +
`indices_economicos_cache` destravam isso de brinde; se o Clearance for monetizar exposição com
SELIC, deve ler daqui em vez de criar série paralela.

Slugs servidos: `ipca` (IBGE/SIDRA, com IPEADATA de reserva), `ipcae`, `selic`, `inpc`, `igpm`,
`igpdi`, `inccdi` (IPEADATA) e `poupanca`, `tr`, `cdi`, `tjlp`, `taxa_legal` (BCB).

**IPCA direto do IBGE (2026-09-24).** Cumprimento de sentença cita "IPCA/IBGE", então a fonte
primária virou o SIDRA (`SidraClient`, tabela 1737, variável 2266, base dez/1993 = 100). O
IPEADATA republica a MESMA série — conferido: 561 meses de 12/1979 a 08/2026, zero divergência —,
por isso fica de reserva sem misturar escala no `indices_economicos_cache`. Ordem: SIDRA → IPEADATA
→ banco. ⚠️ O `SidraClient` é opcional no construtor do `RepositorioIndices` e é resolvido por
`app()` no corpo: o container do Laravel não autowira parâmetro opcional, e na 1ª versão o SIDRA
ficou `null` em produção sem nenhum erro.

**Rótulo diz quem publica (2026-09-24).** `CatalogoIndices` é a fonte única de sigla, nome por
extenso, publicador e origem da série: dropdown, regimes, memória, Excel e PDF mostram
"IPCA (IBGE)", "IGP-M (FGV)", "Poupança (BCB)". O PDF ganha a seção **Fontes dos índices** com a
citação completa de cada índice usado (inclui a SELIC dos juros da Taxa Legal, lida da base legal).
Não reintroduzir rótulo hardcoded em regime nem `strtoupper($slug)` — dava "IPCAE" e "POUPANCA".

**Regime `ipca_puro` (2026-09-24):** "IPCA (IBGE)" — só correção pelo IPCA do SIDRA, sem juros
(`RegimeIpcaPuro`). Antes só existia escondido no Personalizado, que nasce com 1% a.m.

**Salvamento automático (2026-10-02):** o editor avançado salva o preenchimento como rascunho
na conta e conclui após uma prévia válida com valor. Nome opcional, mesmo ID, sem sair da tela.
O rascunho reabre no avançado; buffers locais só cobrem alterações ainda não confirmadas.
Contrato, controle de revisão e persistência no [README da área](README.md#salvamento-automático-2026-10-02).

**Memória rastreável (2026-09-24).** `CorrecaoMonetaria::corrigir()` devolve `trecho` (índice, mês e
número-índice das duas pontas, fator — o mês final é o REALMENTE usado quando defasado); os regimes
repassam `trechos` (Personalizado: um por índice, e o corte só de `deJuros` NÃO parte o trecho). O PDF
imprime, sob cada lançamento, "IPCA (IBGE): 01/2025 = 7.111,86 → 08/2026 = 7.633,23 · fator
1,07330994" — o perito refaz a conta pelo papel. `juros_desde` na linha = data em que os juros DE
FATO começam (antes a coluna repetia só o campo digitado e saía "—" com juros cobrados); PDF e Excel
leem dele. "Emitido em" do PDF usa `HoraBr::de()` — saía em UTC, 3h fora do "gerado em" do cabeçalho.

**Auditoria contra dado oficial (2026-09-24).** Sete cenários de cumprimento de sentença rodados no
motor de produção e refeitos à parte, direto das séries brutas do SIDRA e do SGS. Três bugs:

- **Taxa Legal não era a oficial.** O motor fazia SELIC − IPCA do mesmo mês; a Res. CMN 5.171/2024
  usa outra conta (bate com SELIC e IPCA-15 do mês anterior, por divisão) e o BCB publica o número
  (SGS 29543). 100 mil desde 10/09/2024 davam R$ 19.185,21 de juros contra R$ 18.792,32 oficiais.
  Agora `RegimeTaxaLegal` lê a série oficial; mês sem ela cai no SELIC − IPCA, e sem nenhuma das duas
  vira aviso (antes o IPCA ausente valia 0 e o mês corrente entrava com a SELIC cheia).
- **Série que não cobre o período zerava calada.** `corrigir()` com a data antes do 1º mês da série
  devolvia fator 1 sem dizer nada. O preset Fazenda para débito de 2010 perdia 2 anos de juros
  (poupança só existe desde 2012) e TR antes de 2010 não corrigia. Agora devolve `aviso`, e ele
  chega às Ressalvas da tela, do PDF e do Excel. O preset Fazenda ganhou a fase "TR + 0,5% a.m." até
  06/2012, quando a série da poupança começa (`PresetSentenca::POUPANCA_SERIE`; a Lei 12.703 é de
  04/05/2012, mas em maio a SELIC ainda estava acima de 8,5% e o rendimento era o mesmo).
- **A 1ª variação de toda série acumulada sumia** (`IndiceAcumulado`): a base 100 caía no 1º mês. Agora
  cai no mês anterior. TR passou da diária 226 (1 chamada/ano, só desde 2010) para a mensal 7811 (TR
  do 1º dia do mês, desde 1991, 1 chamada).

**Mês da data-base entra no fator (2026-09-24, decisão do Felipe).** Fator = I(mês final) ÷ I(mês
ANTERIOR ao da data-base) — `CorrecaoMonetaria::mesBase()`, a convenção da Calculadora do Cidadão do
BCB. Antes a base era o próprio mês e perdia um mês de inflação (50 mil de 15/01/2025 a 08/2026:
R$ 53.665,50 → R$ 53.751,36, igual ao BCB). No Personalizado, o mês de um marco já pertence à fase
nova (dez/2021 é SELIC; mar/2015 é IPCA-E): cada segmento vai de `mesBase(início)` a
`mesBase(corte seguinte)`, e o último até o mês da data-alvo — sem sobrepor mês. Cálculo salvo
muda de valor ao reabrir, porque o total é sempre derivado.

Com isso, os 7 cenários batem centavo a centavo com o cálculo independente (o IGP-M difere só no
arredondamento IPEADATA × BCB). **Pendente de decisão (não é bug de código):** (c) O regime "Tema 810"
cobra 1% a.m., mas o Tema 810 manda juros da poupança — continua aberto (o assistente não usa esse
regime; mexer nele muda cálculo salvo no modo avançado).

**Resolvidos em 2026-09-24 (decisão do Felipe, com o assistente — [assistente.md](assistente.md)):**
- (b) O preset "Contra particular" deixou a EC 113 (regra da Fazenda): índice da sentença (padrão
  IPCA) + 1% a.m. até 29/08/2024 e, a partir de 30/08/2024, IPCA + Taxa Legal
  (`PresetSentenca::LEI_14905`). O Personalizado aceita `juros_indice = taxa_legal` — soma simples das
  taxas oficiais, pela MESMA peça do `RegimeTaxaLegal` (`TaxaLegalMensal`).
- (d) Juros da poupança nas fases do preset Fazenda usam `juros_indice = poupanca_juros` = fator da
  poupança ÷ fator da TR no trecho. Vale nas DUAS fases (TR e IPCA-E): nas duas a série 196 carregava
  a TR para dentro dos juros. `poupanca` puro segue disponível para fase montada à mão.
- Conferência com dado real (produção, séries do cache; cálculo refeito em código independente, e a
  Taxa Legal do cache conferida contra o SGS 29543 lido direto do BCB — 25 meses, zero divergência):
  R$ 100.000,00 de 15/01/2024 a 31/08/2026, particular → corrigido R$ 112.696,37, juros
  R$ 26.167,26 (1% a.m. até 29/08/2024: R$ 7.818,37; Taxa Legal 16,281703%: R$ 18.348,89) — motor e
  conta independente iguais ao centavo. R$ 100.000,00 de 15/01/2014 a 31/08/2026, Fazenda →
  corrigido R$ 262.282,94, juros R$ 59.055,73 — iguais ao centavo.

## Modo avançado e assistente (2026-09-24)

Esta calculadora tem duas portas: o **assistente em etapas** (`?fluxo=sentenca|atualizacao`,
[assistente.md](assistente.md)) e este editor, agora "modo avançado". O assistente não calcula
nada: `AssistenteSentenca` traduz as respostas no MESMO payload que este editor manda, e o request o
deriva no servidor. A memória ganhou `cumprimento_cents` (honorários do art. 523, base = principal,
sem multa e sem sucumbência) e `total_devido_cents` (total geral + sucumbenciais + cumprimento;
contratados fora). `total_geral_cents` não mudou de significado.

## Invariantes que não podem ser "simplificadas"

- **Dinheiro é inteiro em centavos, sempre.** Nunca float no meio do cálculo. `Dinheiro::brl()`
  daqui recebe **reais**, então a conversão é só na borda de exibição: `Dinheiro::brl($cents / 100)`.
  Harmonizar o módulo para reais-float destrói a precisão que é o ponto da feature.
- **`valor` da tabela é `decimal(30,6)`, não `(15,6)`.** A SELIC é acumulada desde 1974, atravessa
  a hiperinflação e chega a ~1,3×10¹⁶. Em `(15,6)` o teto é < 10⁹ e o INSERT estoura
  (SQLSTATE 22003), abortando a série moderna e derrubando SELIC pura e Taxa Legal pro nominal.
  Cravado em teste.
- **Taxa Legal (Lei 14.905/2024) só vale de 30/08/2024 em diante** — antes disso o motor emite
  aviso pedindo Tema 810 (`MotorAtualizacaoJudicial::VIGENCIA_TAXA_LEGAL`).
- **EC 113/2021 (09/12/2021)**: dali em diante, correção + juros viram SELIC única. Os presets já
  embutem o corte numa 2ª fase.
- **Tema 810 STF (26/03/2015)**: marco contra a Fazenda — antes, TR + juros da poupança; depois,
  IPCA-E + poupança.
- **Multa** nunca incide sobre base negativa; base é o principal com ou sem juros conforme
  `multa_sobre_juros`.
- **Honorários**: base é `max(0, principal) + (multa, se honorarios_sobre_multa)`. Sucumbenciais e
  contratados são **independentes** — nunca um entra no cálculo do outro.
- **Juros podem começar antes da data-base no Personalizado** (2026-09-24): o trecho anterior rende
  juros sobre o valor nominal e não corrige (Súm. 362 + Súm. 54). Os demais regimes ainda cortam
  os juros na data-base.
- **`RegimePersonalizado::aplicar` é a lógica mais delicada do módulo**: quebra o intervalo em
  segmentos nas transições de fase e no início dos juros, aplica índice por segmento, e trata
  juros indexados (série, ex. poupança) separado de juros por taxa fixa. Ler linha a linha antes
  de tentar simplificar.

## Testes

```bash
docker exec oficialdata-app-test-1 sh -c './vendor/bin/pest tests/Unit/Correcao tests/Feature/Correcao'
```

42 testes / 106 asserções. Os **goldens** (`tests/Feature/Correcao/PresetsGoldenTest.php`) são o
critério de aceite da lógica de cálculo — dois casos reais de condenação, com os números
conferidos contra o jusdock:

| Caso | Esperado |
|---|---|
| particular — dano moral | corrigido 816000, juros 0 |
| particular — dano material | corrigido 759007, juros 0 |
| fazenda — cruza Tema 810 + EC 113 | corrigido 116655, juros 13230 |

Qualquer mudança no motor que mexa nesses números é regressão até prova em contrário.

### Gotcha: a suíte roda sem `RefreshDatabase`

`tests/Pest.php:14` tem o trait **comentado**. Os testes vieram do jusdock assumindo rollback por
teste, então cada arquivo que grava índices ganhou `Cache::flush()` + `IndiceEconomicoCache::truncate()`
no `beforeEach`. Sem isso:
- a unique `(indice, mes_referencia)` colide na 2ª rodada;
- pior, o **array cache do `RepositorioIndices` vive o processo inteiro** — uma série cacheada por
  `RepositorioIndicesTest` (cujos fakes de client *têm sucesso*, então cacheiam de verdade) venceria
  as linhas de banco dos testes de regime e falsearia silenciosamente os goldens.

Idempotência verificada rodando a suíte duas vezes seguidas.

## UI — o que mudou em relação ao jusdock

**Nada de Vue/Inertia entrou.** O jusdock é Inertia+Vue; aqui é Blade + Tailwind v4 + Vite, com
roteador SPA próprio (`resources/js/spa.js`) e JS puro por página. `public/js/atualizacao-judicial.js`
segue o padrão dos demais bundles do repo (`window.init<Pagina>` chamado pelo SPA), sem framework
e sem build. O `.vue` de origem serviu só de referência de comportamento durante a migração e não
é citado no código — a proveniência fica neste documento.

Pontos do porte que não são óbvios:

- O SPA dedupa `<script src>` por path, mas chama `window.initCalculoJudicial()` a cada navegação —
  daí a trava `data-calc-init` no container. Sem ela os listeners empilham e a prévia dispara N
  vezes por tecla.
- Estado inicial e presets viajam em `<script type="application/json">`, **não** em `@json` dentro
  de atributo: array aninhado ali já gerou PHP inválido neste repo.
- `store`/`update` respondem JSON com `redirect` quando a chamada é AJAX. Devolver o 302 faria o
  `fetch` segui-lo e trazer o HTML da página inteira de volta.
- A prévia guarda contra resposta fora de ordem (contador de requisição): só a última pinta a tela.

**Export exige cálculo preenchido.** PDF e planilha ficam desabilitados enquanto não houver ao
menos um lançamento com valor, e também durante o recálculo — senão sairia documento em branco
com cara de peça oficial, ou o PDF do estado anterior ao que está no formulário. O guard existe
nos dois lados: botão desabilitado na tela e **422 no servidor** (`recusarExportVazio`), porque
botão desabilitado não é defesa contra teclado, replay de request ou script.

Não exigimos que o cálculo esteja **salvo** para exportar — o documento é montado a partir do
payload enviado, não do banco, então um cálculo preenchido e ainda não salvo exporta os números
certos. (O jusdock exigia `!!props.calculo && !formularioTocado`; aqui isso seria fricção à toa.)
O caminho de compatibilidade `valor_causa_base_cents` → débito único conta como conteúdo e passa
no guard — cravado em teste.

**Excel foi reescrito**, não portado: o jusdock usa `Maatwebsite\Excel`, que não existe aqui.
`AtualizacaoJudicialXlsxBuilder` usa `openspout` via `XlsxReport`/`ReportTheme`, seguindo
`ClearanceXlsxBuilder`. O PDF usa o layout canônico `reports.layout` (dompdf), não o HTML solto
do jusdock.

## Bugs herdados que foram corrigidos no porte

- **`indice_correcao` era `required_with:data_correcao`** (e vice-versa) na validação do jusdock,
  mas o payload da tela manda `indice_correcao: null` em todo regime que não seja personalizado —
  porque aí é o próprio regime que dita o índice. Efeito: salvar Taxa Legal, Tema 810 ou SELIC
  pura com "corrigir até" preenchido devolvia **422 sempre**. O par de regras foi removido.
  Cravado em teste. **O bug existe no jusdock** — mesma regra, mesmo payload.
- **PDF chamava `Carbon::parse($form['data_correcao'])` sem checar null**, o que renderiza a data
  de hoje como se fosse a data de correção pedida. Agora vira `—`.

## Não portado

- **Código morto:** `CalculadoraHonorarios`, `ComponenteHonorario`, a tabela `componentes_honorario`
  e seus 8 testes. Nada os chama no jusdock — o cálculo real de honorários vive em
  `MotorAtualizacaoJudicial::calcular()`. São uma abstração alternativa ("percentual/fixo sobre uma
  base"); reabrir só se houver motivo.
- **As 12 migrations incrementais** (`add_correcao`, `add_campos_simples`, `add_fases`…) entraram
  colapsadas no schema final: uma por tabela.

## Pendente

- Validação manual end-to-end na tela (a suíte cobre backend, exports e escopo por usuário, mas
  não substitui abrir e conferir um cálculo real contra uma sentença).
- Exports não têm gate de entitlement, ao contrário dos demais exports do produto
  (`RequiresEntitlement::class.':export,excel'`). Foi decisão explícita — a feature é gratuita —,
  mas é a única inconsistência com o resto do repo e merece revisão se a política mudar.

- [x] 2026-10-02 — Editor avançado com rascunho e conclusão automáticos, prévia invalidada desde a edição e ajuda mantida no fim do editor.
