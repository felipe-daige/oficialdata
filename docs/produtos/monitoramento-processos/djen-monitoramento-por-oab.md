---
status: em-andamento
atualizado: 2026-12-20
owner: OficialData
tags: [produtos, monitoramento-processos, djen, oab, prazos, alerta]
---

## Acompanhamento visual — 25/10/2026

- [x] OAB usa a Rede Oficial canônica de Processos, com titular/inscrição no centro e fontes/etapas ao redor; o endpoint e os dados de `ProgressoOab` são os mesmos. Contagem encerrada sem resultado por origem fica neutra, parcial não vira sucesso e sessão/conexão interrompem a espera com aviso. [Contrato compartilhado](../../plataforma/design-system/progresso-card.md#processos--rede-oficial-canônica-25102026).

Log 25/10/2026 — OAB integrada ao acompanhamento compartilhado; validação de navegador nos dois temas em 320–1440 px, sem varredura real.

Log 25/10/2026 — `/app/oab` perde título "Monitoramento por OAB" e subtítulo; cabeçalho fica só com o selo do DJEN e "Ver monitoramento processual", centralizados. Validado claro/escuro em 390 e 1440 px.


# DJEN — monitoramento por OAB e detecção de prazo

- [x] 20/12/2026 — [Carteira OAB na Bahia](../../provedores/tjba/sistemas.md#carteira-oab-no-pje-2x) com conferência da inscrição nos dois graus do PJe, sem duplicar os CNJs da Militância.

Log 20/12/2026 — O progresso informa o grau com leitura parcial. Uma retomada de outra fonte preserva esse aviso e dispensa outra consulta paga ao PJe.

Atualização 2026-10-04: `CarteiraTribunalOab` não repete consulta quando o provider retorna
a relação integral com todas as páginas já coletadas (Projudi TJBA), nem persiste raw de
resposta não-sucesso. Regressão: provider com duas páginas completas recebe uma única chamada;
3 testes/9 asserções aprovados. API Militância TJBA integrada à carteira, com cobertura parcial e preservação das fichas; leitor e integração 10 testes/47 asserções.

> **F3 implementada e aberta à base desde 2026-10-01, respeitando limites do plano.** Rotas, controller, views, jobs e testes conferidos em 2026-09-30. As demais fases abaixo ainda incluem especificações e pendências.

## Por que isto existe

Três lacunas medidas em `lacunas-cobertura.md`, e **uma fonte resolve as três**:

| lacuna | situação hoje | com DJEN |
|---|---|---|
| Prazos só no e-SAJ | agenda VAZIA nos 5 tribunais PJe | intimação com prazo no texto |
| Sem 2ª instância | 8 tribunais só no 1º grau | `Gabinete Desembargador…` aparece |
| 18 estaduais descobertos | TJRS, TJPR, TJSC, TJGO, TJDFT, TJBA… | **18 de 18 respondem** |

E abre um modelo de negócio que não temos: **monitorar por OAB**, não processo a processo. Uma
consulta com a OAB de um advogado devolveu **5.402 intimações**. É assim que escritório trabalha —
ele quer o que saiu PARA ELE hoje, não vigiar 300 processos um a um.

🔴 **A diferença que faz o DJEN servir onde o DataJud não serve:** DataJud tem 2 a 4 semanas de
atraso; **o DJEN tem dado do próprio dia** (medido: `data_disponibilizacao: 2026-09-02` em 18
tribunais, na mesma data da medição). É fonte de ALERTA, não de backfill.

## A API

`GET https://comunicaapi.pje.jus.br/api/v1/comunicacao`

⚠️ **Exigia proxy BR quando a produção era alemã** — `403` direto, `200` pelo proxy. Mesma trava do
PJe. ✅ **Remedido em 2026-09-10, do host de São Paulo: `200` DIRETO**, 161 KB em 0,89 s, sem proxy
nenhum. A trava era geo/ASN e caiu com a migração de 2026-09-06 — ver
[`../../plataforma/egresso-e-proxies.md`](../../plataforma/egresso-e-proxies.md).
⚠️ **Não precisa de captcha, token nem login.**

### Parâmetros MEDIDOS

| parâmetro | funciona | nota |
|---|---|---|
| `numeroProcesso` | ✅ | 20 dígitos sem máscara |
| `numeroOab` + `ufOab` | ✅ | **o eixo do produto** — 5.402 resultados numa OAB real |
| `siglaTribunal` | ✅ | filtra de verdade (conferido: 1º registro bate) |
| `dataDisponibilizacaoInicio` / `Fim` | ✅ | essencial para a varredura diária |
| `pagina` / `itensPorPagina` | ✅ | página 2 devolve ids distintos |
| `cpfCnpj` | 🔴 **IGNORADO** | devolve o mesmo que um parâmetro inventado — provado |
| `nomeParte` | 🔴 **IGNORADO** | idem |

🔴 O teste que prova a armadilha: `?parametroInvalidoXYZ=abc` devolve `count=10000` e o MESMO
primeiro registro que `?cpfCnpj=02558157000162`. **Filtro ignorado devolve o índice inteiro** — quem
não conferir vai apresentar "as intimações do cliente" mostrando as de outra pessoa.

### 🔴 Três correções medidas em 100 registros reais (2026-09-02)

Feitas depois de escrita a spec, sobre uma amostra de 100 registros de uma OAB real. As três mudam
a implementação:

**1. `texto` NÃO é limpo.** A spec dizia "TEXTO LIMPO, sem HTML". Medido: **52 de 100 vêm com
HTML** — STJ (17), TRF4 (20), TJSC, TJRJ, TJMG, TJPR, TRF2, TJRS. 20 com entidades (`&aacute;`), e
um registro com **211.414 chars**. Precisa de strip + decode antes do classificador, e de teto de
tamanho antes de gravar.

**2. O prazo em dias é raro.** A spec dizia "2 de 3 traziam". Medido nas 85 intimações da amostra:
`prazo … N (extenso)` em **16**, `prazo de N dias` em **14**, qualquer "N dias" em **24**, a
palavra `prazo` em **27**. Ou seja **cerca de 2 em cada 3 intimações entram na agenda com início e
SEM vencimento**. A regra "não inventar prazo" continua certa — mas ela governa a maioria dos
casos, não a minoria.

**3. `data_disponibilizacao` NÃO é o início do prazo.** CPC art. 224 §2º: publicação é o primeiro
dia útil seguinte à disponibilização; §3º: a contagem começa no dia útil seguinte à publicação. O
`ClassificadorMovimentacao` grava em `prazo_inicio_em` a `Data da Publicação` do e-SAJ, que **já é
a data legal**. Jogar `data_disponibilizacao` no mesmo campo mistura duas semânticas e erra 1–2
dias úteis, com feriado forense por tribunal por cima.

➡️ **Consequência de ordem:** o calendário forense (dias úteis + feriados por tribunal) deixa de
ser item solto e vira **pré-requisito do F2**. Sem ele o F2 entrega meia agenda — e conserta também
a agenda do e-SAJ, que hoje marca início e nunca vencimento.

### Campos que a spec não listou e que importam

`meio` (D=98, E=2 na amostra) · `meiocompleto` · `tipoDocumento` · `nomeClasse` / `codigoClasse` ·
`ativo` · `status` · **`motivo_cancelamento`** · **`data_cancelamento`**.

🔴 **Publicação pode ser CANCELADA e republicada.** A amostra veio 100% ativa, então esse caminho
**nunca vai ser exercitado por acaso** — precisa de varredura de reconciliação própria. Sem ela a
agenda segura prazo que foi anulado.

⚠️ E `count` **satura em 10000** para qualquer consulta: não é total. O filtro `siglaTribunal`
funciona de verdade (conferido: 40/40 no tribunal certo), mas quem ler `count` como volume vai
reportar número inventado.

### O que cada registro traz

```
data_disponibilizacao   2026-08-17          <- a data que inicia o prazo
siglaTribunal           TJMG
tipoComunicacao         Intimação           <- o gatilho do prazo
nomeOrgao               TJMG - 12ª CÂMARA CÍVEL
texto                   (até 11.924 chars, TEXTO LIMPO, sem HTML)
numero_processo         12602823119998130024
numeroprocessocommascara 1260282-31.1999.8.13.0024
link                    (permalink no portal do tribunal)
destinatarios           [{nome, polo}]      <- partes COM polo
destinatarioadvogados   [{nome, numero_oab, uf_oab}]
```

## Cobertura medida

**Estaduais que hoje NÃO temos — 18 de 18 respondem, com dado do dia:**
TJRS · TJPR · TJSC · TJGO · TJDFT · TJBA · TJPA · TJES · TJMS · TJMT · TJPB · TJRN · TJPI · TJSE ·
TJRO · TJTO · TJAP · TJRR

**Federais, trabalhistas e superiores: 14 de 15.** Só o STF veio vazio.

## O que construir

### F1 — fonte DJEN por processo
`DjenProvider` + `DjenIntimacoesFonte`, slug `djen/processo`. Passa pelo container de RPA **ou** por
HTTP direto com o proxy BR (é JSON, não precisa de navegador — decidir na implementação; HTTP direto
é mais barato).

### F2 — o gatilho de prazo 🔴 a lacuna crítica
`ClassificadorMovimentacao` hoje deriva `prazo_inicio_em` de padrões que só existem no e-SAJ
(`Data da Publicação:`, `Relação: 0084/2026`). O DJEN entrega o equivalente estruturado:
`tipoComunicacao = Intimação` + `data_disponibilizacao`.

⚠️ **O prazo em dias está no TEXTO, em português** — `"prazo comum de 15 (quinze) dias"`,
`"prazo comum de 5 (cinco) dias"`. Extrair exige regex sobre o texto, e **nem toda intimação declara
prazo** (medido: 2 de 3 traziam). Quando não houver, gravar a data de disponibilização e NÃO
inventar o prazo — prazo errado é pior que prazo ausente.

### F3 — monitoramento por OAB (produto novo) — SPEC aprovada (2026-09-29)

> **ABERTO desde 2026-10-01.** `monitoramento_oab.publico` tem default verdadeiro; limites por plano continuam aplicados. Fechar sem deploy: `MONITORAMENTO_OAB_PUBLICO=false` e `config:cache`.
>
> ✅ **CONSTRUÍDO e no ar em 2026-09-29** (commits `70932091`..`9a7ebe5c`), aguardando o teste do
> Felipe. Tela `/app/oab` (DIREITO › Monitoramento por OAB, e Ctrl+K). Peças: `App\Services\Djen\`
> (`DjenClient`, `DjenTexto`, `RegistrarComunicacoesDjen`, `VarreduraOab`, `NotificadorIntimacoesOab`,
> `CarteiraTribunalOab`), jobs `BackfillOabDjenJob`/`BuscarCarteiraOabJob`, comando
> `oab:varrer-djen` (a cada 2 h, 7h–21h; `--dias=30` domingo 03:30) e rebusca da carteira sábado
> 02:00. Carteira pelo tribunal lê só a RELAÇÃO (`somente_relacao`, sem abrir ficha). Testes em
> `tests/Feature/Oab/` e `tests/Unit/Consultas/Djen/`, no banco próprio `tests/phpunit-oab.xml`.
> Smoke de leitura em prod: `DjenClient` com SP117177 → `count=3521` em 3,1 s (bate com a medição).
> **Revisão final (`77103e5c`):** o histórico anda em PASSOS com cursor (`BackfillOabDjenJob`, <600 s
> do worker); DJEN fora do ar é `DjenIndisponivel` e reagenda, nunca conclui pela metade; janela
> saturada fatia ano→mês→dia; varredura = um `VarrerOabDjenJob` por OAB; a movimentação do DJEN nasce
> notificada e fica FORA da âncora da linha de base do `PersistenciaProcessos`; processo nascido do
> DJEN tem `grau` nulo. Pendências menores registradas: contagens da tela, dedup do alerta entre duas
> OABs da conta, inscrição suplementar com letra, filtros por tribunal e "parados" ainda não construídos (filtro por titular e agrupamento entregues em 2026-09-30, ver §Revisão da tela).

> Desenho acordado com o Felipe em 2026-09-29. **F3 construída; abertura pública pendente.** Números na §Acervo por OAB e na
> §Medições para o F3, logo abaixo.

#### A promessa (e o que ela NÃO é)

**"Nenhuma intimação perdida":** toda comunicação publicada no DJEN para as OABs do escritório, em
qualquer tribunal, no mesmo dia. **Não** é "todos os seus processos": pela OAB isso é impossível de
garantir (tribunal sem busca por OAB, teto de 1.000, procurador de PJ fora da lista, processo parado
que nunca publica). O card do plano e a tela dizem isso; é também a proteção do CDC.

#### Onde fica em relação ao que já existe — duas camadas, uma tela

| | OAB (novo) | Monitoramento processual (existe) |
|---|---|---|
| vigia | o ADVOGADO | UM processo escolhido |
| entrega | carteira (lista) + intimações publicadas do dia | TODA movimentação, inclusive não publicada |
| custo nosso | ~R$ 0 (DJEN grátis; busca no tribunal R$ 0 no e-SAJ, R$ 0,01 no eproc) | por verificação |
| no plano | **ilimitado** em intimações; teto de **OABs** | **cota** de processos |

A carteira da OAB é de onde o cliente escolhe o que acompanhar por completo: o botão "Acompanhar
completo" num processo da carteira liga o monitoramento de sempre (`processos.monitorado`),
consumindo a cota. Uma camada alimenta a outra; não competem.

#### Fluxo

1. **Cadastro:** o cliente informa número + UF (`App\Support\Oab` aceita qualquer grafia). Pode
   cadastrar várias — a equipe do escritório e as inscrições suplementares do mesmo advogado.
   Mostramos o NOME do titular que o DJEN devolve, para o cliente confirmar que é a OAB certa.
2. **Backfill do DJEN** (fila, minutos a ~1 h numa OAB grande): histórico inteiro da OAB, consultado
   **com o prefixo da UF** (`numeroOab=SP117177`, superconjunto medido). Cada processo com
   comunicação entra na carteira (origem `djen`).
3. **Estados sugeridos pelos dados:** "encontramos intimações suas também em PR, MG, RJ" —
   pré-marcados, e o cliente adiciona outros à mão. A UF da OAB vem marcada sempre.
4. **Busca por OAB nos tribunais dos estados marcados**, onde `aceitaBuscaPorOab()` for verdadeiro:
   só a RELAÇÃO (sem abrir ficha), processo entra na carteira com origem `tribunal`. Onde não houver,
   a tela diz "neste tribunal, só processos com intimação".
   TJMT (2026-10-15): pela Consulta Processual unificada, em três grafias da OAB (`MT20607`,
   `20607`, `20607MT`) — ver `docs/provedores/tjmt/consulta-processual.md`.
5. **Todo dia:** varredura do DJEN por OAB na janela do dia anterior + hoje, país inteiro, SEMPRE —
   independente dos estados marcados. Comunicação nova = alerta + processo entra/atualiza na carteira.
6. **Toda semana:** (a) reconciliação de cancelados — rever os últimos 30 dias e marcar
   `status=C`/`motivo_cancelamento` (medido: 60 numa OAB); (b) rebusca da relação nos tribunais
   marcados, para achar processo novo que ainda não publicou.

#### Tela (dentro de DIREITO › Monitoramento processual)

- **Minhas OABs:** lista com titular, UF, estados varridos, última varredura, contagem de
  intimações da semana; botão adicionar/remover.
- **Intimações:** feed por data (hoje, ontem, semana), com tribunal, órgão, tipo, processo, trecho do
  texto e link oficial. Cancelada aparece riscada com o motivo. Prazo: "a conferir" até existir o
  calendário forense (F2); nunca inventar vencimento.
- **Carteira:** processos da OAB com origem (`DJEN`/`tribunal`/`ambos`), data da última intimação e
  botão "Acompanhar completo". Filtro por tribunal e "sem intimação há 6 meses" (os parados).
- **Cobertura por tribunal** (chips): ✅ carteira completa pela busca · ⚠️ só com intimação · ❌ fora
  do DJEN (STF). Lida da mesma lista de `aceitaBuscaPorOab()`, nunca de texto à mão.

#### Dados

🔴 **Regra do projeto: NUNCA migration nova** — as tabelas entram editando uma migration existente,
com o delta aplicado à mão em produção e registrado em `docs/plataforma/schema.md` no mesmo commit.

- `oabs_monitoradas` — `account` dona, `numero`, `uf` (único por conta), `titular_nome`,
  `estados` (jsonb de UFs), `status`, `backfill_concluido_em`, `ultima_varredura_em`.
- `oab_processos` — pivô OAB × `processos` com `origem` e `primeira_vez_em` (um processo pode ser de
  duas OABs do mesmo escritório). O processo nasce em `processos` com `monitorado = false`.
- `djen_comunicacoes` — `id` do DJEN (único: é a chave da reconciliação), `processo_id`,
  `data_disponibilizacao`, `tipo`, `orgao`, `texto` limpo (strip HTML + decode + teto de tamanho —
  medido: 52% vem com HTML, um com 211 mil chars), `link`, `status`, `cancelada_em`, `motivo`.
  Projeta uma `processo_movimentacoes` por comunicação (F4 de graça: a trilha e a linha do tempo
  passam a ter o teor).

#### Cobrança e plano

Intimações ilimitadas; teto de OABs por plano (número vem do redesenho dos planos, não daqui). Busca
nos tribunais incluída (custo medido ~R$ 0). "Acompanhar completo" consome a cota do monitoramento
processual existente.

#### Capacidade

`x-ratelimit-limit: 20` por janela; consulta diária leve (1 página na maioria das OABs) responde em
3–7 s. 1.000 OABs ≈ 1.000 requisições/dia — cabe, com fila e respiro. Backfill é o caro: OAB com
`count` ≥ 10.000 (satura) exige fatiar por janela de data.

#### Decisões do dono (2026-09-29)

1. **OAB de terceiro: PERMITIDO.** O DJEN é público; a tela mostra o nome do titular e não exige
   declaração.
2. **Sem teto de OABs por plano nesta entrega** — primeiro funcionar e ser testado pelo Felipe; o
   número entra com o redesenho dos planos. Nada é cobrado pelo monitoramento por OAB por ora.

#### Medições para o F3 (2026-09-29)

- **Soma das fontes no TJSP** (3 OABs SP): o DJEN sozinho acha **78–82%** da carteira conhecida; a
  busca no e-SAJ sozinha, **30–43%**; o que só o e-SAJ traz (63–96 por OAB) é quase todo parado
  (amostra: 17 de 18 Suspenso/Extinto). Fora do TJSP, só o DJEN enxerga: 20 a 185 processos por OAB,
  em 7 a 13 tribunais (TRT2, TRF3, STJ…). Entre 63% e 65% dos processos do DJEN tiveram intimação nos
  últimos 6 meses.
- **OAB de outro estado é aceita pelo e-SAJ:** TJAL 4/4, TJSP 2/2, TJCE 2/4, TJAC 1/4 devolveram
  processos. Mas o processo da intimação muitas vezes NÃO está lá porque o tribunal já abre processo
  novo em outro sistema — TJCE `3…-2026`, TJAC `50…-2026`, TJSP `4…` (eproc). 🔴 **TJCE e TJAC estão
  migrando para fora do e-SAJ**: a busca por OAB neles cobre o acervo antigo; o novo só vem pelo DJEN
  até plugarmos o sistema novo. (Conferida só a 1ª página da relação.)

### Busca única — um botão para número CNJ, CPF/CNPJ e OAB (2026-09-30)

Decisão do Felipe: em vez de uma porta por eixo, **um botão "Buscar processos"** no cabeçalho de
`/app/processos` e do acervo (`x-processos.acoes-cabecalho`), com o fluxo num modal. O campo reconhece
o que foi digitado (`public/js/busca-processos.js`, `BuscaProcessos.reconhecer`):

| digitado | reconhece | segue para |
|---|---|---|
| 20 dígitos, com ou sem máscara | número CNJ | o modal de número de sempre, **já preenchido** |
| 11 dígitos / 14 posições (CNPJ alfanumérico incluso) | CPF / CNPJ | o modal de documento de sempre, **já preenchido** |
| UF + número (`SP 117.177`, `117177/SP`) | OAB | "Acompanhar OAB" → `POST /app/oab` → `/app/oab` |
| 15 dígitos sem pontuação (27/10/2026) | PROAD (processo administrativo do TJGO) | "Consultar PROAD" → `/app/processos/proad-tjgo?numero_proad=…` (grátis) |

Desde 27/10/2026 painel e acervo usam a MESMA caixa, inline e sem modal: o componente
`x-processos.caixa-adicionar` ("Adicionar processos", botão "Buscar", link "Cobertura"). O rótulo
padrão do botão vem de `data-rotulo` (sem ele, "Continuar") e a ajuda da caixa vazia, de
`data-vazio`. Aos 15 dígitos a máscara de CNPJ da digitação é desfeita para não esconder um PROAD.

🔴 **Não é um segundo caminho de cobrança.** Os botões antigos (`btn-novo-processo`,
`btn-buscar-documento`) continuam no DOM, ocultos: o `processos.js` liga os modais por eles, e o modal
único os aciona e dispara `input` no campo — preço, cobertura e cliente continuam onde sempre
estiveram. Testes: `tests/Frontend/busca-processos.test.mjs`, `tests/Feature/Monitoramento/BuscaUnicaTest.php`.

### F4 — teor por DJEN nos processos já monitorados
Casar `numeroProcesso` com os processos na carteira e enriquecer a movimentação com o texto integral.

## Medições (reproduzir antes de mexer)

```bash
PX="http://oficialdata:<senha>@147.15.13.82:44311"   # RPA_PROXY_* do .env
B=https://comunicaapi.pje.jus.br/api/v1/comunicacao

curl -s -x "$PX" "$B?numeroProcesso=12602823119998130024"          # 14 publicações
curl -s -x "$PX" "$B?numeroOab=95237&ufOab=RJ&itensPorPagina=3"    # 5.402
curl -s -x "$PX" "$B?siglaTribunal=TJRS&itensPorPagina=1"          # dado do dia
curl -s -x "$PX" "$B?parametroInvalidoXYZ=abc&itensPorPagina=3"    # prova do filtro ignorado
```

## Acervo por OAB — medição de 2026-09-29 (veredito sobre "ilimitado por OAB")

Pergunta: com OABs reais, quanto do acervo do advogado o DJEN traz, desde quando e que tribunais
faltam — e dá para vender "monitoramento ilimitado por OAB" nos planos novos?

**Veredito: vendável como ALERTA DE INTIMAÇÕES, não como "todo o seu acervo".** Promessa honesta:
*"toda intimação publicada para a sua OAB, em todos os tribunais, no mesmo dia"*. Prometer a
carteira completa exige somar a busca por OAB do próprio tribunal (§Busca por OAB direto no
tribunal), que só existe em parte deles.

### Método

Gabarito = relação por OAB do e-SAJ TJSP (`cbPesquisa=NUMOAB`, 1º `cpopg` + 2º `cposg`, R$ 0, sem
captcha), que lista processo antigo e parado. Contra ele, o DJEN INTEIRO da mesma OAB, paginado.
Quarta OAB (MG) contra os processos da nossa base em que ela aparece em `processos.polos`.
Scripts em `storage/app/arquivo-assets-20261015/historico-referencia/tecnico/referencias/djen-oab-medicao/` (`djen_oab.py`, `esaj_oab.py`, `analise.py`,
`faltantes.py`, `inicio.py`).

| OAB | DJEN (com. / proc. / tribunais) | gabarito no DJEN | distrib. 2025–26 | 2024 | 2020–22 | ≤2019 |
|---|---|---|---|---|---|---|
| 222736/SP | 1.460 / 326 / 8 | 90/171 = 53% | **17/17** | 21/26 | 12/22 | 31/90 |
| 216332/SP | 1.871 / 344 / 10 | 50/113 = 44% | **11/11** | 9/11 | 11/22 | 11/60 |
| 117177/SP | 3.521 / 554 / 14 | 83/179 = 46% | **24/27** | 24/29 | 9/31 | 9/69 |
| 125867/MG | 1.394 / 424 / 4 | 75/150 = 50% (base própria) | — | — | — | — |

### O que explica o que falta

- **Processo parado não publica.** Amostra de 20 ausentes da 222736/SP: 18 com ZERO comunicação no
  DJEN (por `numeroProcesso`) — e 17 dos 18 estão `Suspenso`/`Extinto` no e-SAJ. Não é falha do
  DJEN: não houve publicação.
- **Intimação endereçada a OUTRO advogado da parte.** 2/20 na 222736/SP; **15/15** na 125867/MG
  (advogado de grande litigante — a intimação sai para outro nome da banca). Escritório precisa
  cadastrar TODAS as OABs da equipe — casa com o teto de OABs por plano.
- **O DJEN traz MAIS do que o e-SAJ lista:** 218, 253 e 295 processos TJSP fora do gabarito —
  eproc do TJSP (número `4…`, que o e-SAJ nem abre) e processos em que a OAB é intimada sem estar
  cadastrada nas partes.

### Desde quando (sondagem por tribunal, contagem numa semana de cada ano)

**Todos os TJs e TRFs publicam continuamente desde ~jun/2025.** Antes é colcha: TJMA, TJPR, TJPA,
TRF3 desde 2021; TJMG desde 2022; TJCE, TJMT, TJRN, TJRO desde 2023; TJDFT, TJPE, TJMS, TJBA
desde 2024; **TJSP, TJES, TJGO, TJTO, TJRR, TJAC só a partir de 2025** (TJSP teve piloto em
ago/2023 e é contínuo desde mar–mai/2025); STJ, TST e TRTs a partir de 2024–25.
🔴 **STF não responde** (erro em todas as janelas) — confirma o "só o STF veio vazio" de 2026-09-02.

### 🔴 Três correções para a implementação

1. **Consultar a OAB COM o prefixo da UF** (`numeroOab=SP117177`). É superconjunto estrito:
   `MG125867` = 1.394 contra 1.385 de `125867`, **0 perdidas e 9 a mais** (TJMG, set/2025, gravadas
   no formato `MG125867`). SP: +10, +16, +5, +7. A grafia varia no próprio `numero_oab`
   (`99455`, `MG099455`, `SP0254853N`) — casar destinatário normalizando dígitos.
2. **Cancelamento acontece de verdade:** 60 comunicações `status=C` com `motivo_cancelamento` numa
   OAB só (222736/SP), e nelas `destinatarioadvogados` vem **nulo**. A reconciliação de cancelados
   não é opcional, e o código não pode supor lista de destinatários.
3. **Vazão:** ~1 página de 50 por minuto sob carga (100/página responde `500 muito ocupado`),
   `x-ratelimit-limit: 20`. Varredura diária por data cabe folgado; o backfill inicial de uma OAB
   grande leva ~1 h e vai para fila.

### Busca por OAB direto no tribunal (censo de 2026-09-29)

| família | tribunais medidos | busca por OAB | limite / custo |
|---|---|---|---|
| e-SAJ | TJSP ✅ · TJCE ✅ · TJAC ✅ · TJAL ✅ · TJMS ⚠️ captcha · TJAM ❌ vazio | `cbPesquisa=NUMOAB`, valor `{num}{UF}`; página >1 **só por `trocarPagina.do`** (repetir `search.do` = "múltiplas consultas simultâneas") | relação trava em 1.000; R$ 0 (TJMS: captcha que o `EsajProvider` já compra) |
| eproc | TJMG ✅ 16 · TJSC ✅ 1.000 · TJRJ ✅ 19 · TJRS não medido (residencial) · TRF6 formulário diferente | `txtStrOAB` = UF + número com **zeros até 6 dígitos** (`SC014290`; `SC14290` dá "Nenhum registro") | 1 captcha/consulta; teto 1.000. ⚠️ TJMG: só **4 de 47** processos 1º grau da nossa base — procurador de pessoa jurídica não entra na lista |
| Projudi | TJPR | `oab` + `oabUF` existem, mas **"Comarca deve ser informada"** | 1 reCAPTCHA (R$ 0,03) POR COMARCA |
| PJe 2.x | TJDFT | `OAB` + `estadoOAB` aceitos e **sempre 0**; `nomeAdvogado` funciona (teto 300, janela `dataAutuacao` ≤ 12 meses no front) | R$ 0; nome traz homônimo |
| PJe TRTs | 22 TRTs | `oabAdvProcesso` exige login (`SJT-004`) | — |

✅ **Construído em 2026-09-29 — a OAB é o 3º eixo do provider** (ao lado de `processo` e
`documento`): `params['oab']` em qualquer grafia (`SP117177`, `117177/SP`, `OAB/SC 14.290`) →
`App\Support\Oab` escreve a grafia de cada portal. `EsajProvider` usa o mesmo `search.do` do
documento com `cbPesquisa=NUMOAB` (captcha do TJMS e colégio recursal inclusos); `EprocProvider`
preenche `txtStrOAB`. OAB mal escrita é recusada antes da origem (nenhum captcha gasto). A fonte só
repassa a OAB onde ela foi MEDIDA — `EsajProcessosFonteBase::aceitaBuscaPorOab()`: TJSP 1º/2º, TJCE,
TJAC, TJAL, TJMG, TJSC e TJRJ 1º grau (TJAM fica fora: vazio falso). Smoke real: TJSP 155
(= gabarito), TJCE 27, TJSC 1.000 (teto) a R$ 0,01. Testes: `tests/Unit/Support/OabTest.php`,
`tests/Unit/Advocacia/BuscaPorOabTest.php`. **Falta:** medir os 2º graus restantes (e-SAJ AL/CE/AC/MS,
eproc MG/SC/RJ), e o F3 (tipo de alvo OAB na tela, catálogo e preço) — nada chama `oab` ainda.

➡️ **Desenho decorrente:** DJEN por OAB = alerta diário em todo o país (R$ 0). Busca por OAB no
tribunal = inventário da carteira (inclusive parados) onde existir — e-SAJ e eproc. Processo parado
confere raro, pelo tribunal. Onde o tribunal não busca por OAB, o card diz "só o que for publicado".

## O que o DJEN NÃO faz

- **Não substitui a trilha.** Só o que foi PUBLICADO no diário: 14 publicações contra 699
  movimentos no mesmo processo. Processo que anda sem publicação não aparece.
- **Não acha por CPF/CNPJ** — provado que o parâmetro é ignorado. Descoberta continua sendo e-SAJ/PJe.
- **Não traz a ficha** (classe, valor da causa, partes do processo como cadastro).


## Revisão da tela — 2026-09-30

- [x] Resumo com limites explícitos (100 publicações/500 processos), tipografia legível, layout responsivo e leitura expandida.
- [x] `DjenTexto` remove CSS/scripts, preserva parágrafos e limpa prefixo CSS legado na exibição, sem regravar o acervo. Separa campos conhecidos de identificação colados; parágrafos já perdidos não podem ser reconstruídos integralmente.

- [x] Segunda revisão: cartões mostram prévia de 220 caracteres do teor; cabeçalhos reconhecidos (relator, partes, advogados) ficam em ficha na leitura expandida, sem duplicar o cabeçalho no corpo. Sem fronteira explícita, preserva-se o texto com leitura expandida. Tribunal ganha linha própria abaixo da data, sigla destacada e logo oficial via `x-logo-tribunal`. Regressão cobre o agravo TJMS informado pelo usuário.

- [x] Resumo útil substitui a prévia cortada: decisão/recurso/motivo para não conhecimento explícito e providência/destinatário para manifestação da parte autora. Sem padrão seguro, não gera conclusão e oferece a leitura completa. Formato paulista `Processo CNJ - classe - assunto` separa partes citadas, ato e advogados (deduplicação idêntica apenas na apresentação), preservando texto não reconhecido. Testes incluem os dois exemplos reais e renderização Blade sem banco.

- [x] Remover OAB oferece manter (padrão) ou também parar os processos associados em acompanhamento. `DELETE /app/oab/{id}` aceita `parar_processos` booleano; transação bloqueia OAB/processos da própria conta, chama `MonitorarProcessoService::desativar` e só então remove a OAB. Inclui associados compartilhados com outra OAB (aviso explícito), sem apagar o acervo ou desligar outras OABs. Falha reverte tudo; ausência do parâmetro preserva acompanhamentos.

- [x] Publicação sem resumo e com processo associado oferece “Verificar consulta do processo”: usa o endpoint existente `POST /app/processos/verificar-cobertura`, sem consulta externa/cobrança. Exibe cobertura, valor por verificação, link ao detalhe e, sem cobertura, motivo e portal oficial HTTPS quando disponível. Não ativa acompanhamento automaticamente.

- [x] Listas paginadas no servidor (2026-09-30): publicações 15/página (`pi`), processos encontrados 20/página (`pc`), `OabController::paginar` com clamp na última página; `oab.js` troca só a lista (`data-oab-lista`/`data-oab-pagina`) e o rodapé da outra, com fallback de navegação comum.

- [x] Várias OABs na conta (2026-09-30): `App\Support\TitularesOab` agrupa por `titular_nome` (sem acento/caixa; sem titular = grupo próprio). Com 2 titulares ou mais aparece o seletor `?t=<chave>` (link SPA, preservado na paginação), que recorta publicações, processos, cobertura e resumo; "Minhas OABs" agrupa por titular. A publicação que cita duas OABs da conta aparece uma vez (`min(id)` por `djen_id`), com o selo "Para OAB …"; o processo da carteira também leva o selo. O resumo passou a mostrar os totais reais (antes contava a página). OAB sem titular e com histórico concluído diz "Nenhuma publicação no DJEN" em vez de "buscando o titular…" (medido: SP 11555 → `count=0`). Pendente: o **alerta** por e-mail ainda sai uma vez por OAB (`NotificadorIntimacoesOab`). Testes: `tests/Feature/Oab/OabVariasInscricoesTest.php`, `tests/Unit/Support/TitularesOabTest.php`.

- [x] Teto de OABs por plano + chave de abertura pública (2026-09-30): capability `oabs_monitoradas` (`EntitlementService::oabsMonitoradasInclusas`, escada 1 · 3 · 10 · 30) barra `POST /app/oab` com `422 {ok:false, upgrade:true}` quando a conta já tem o teto de OABs `ativa`; recadastrar a mesma OAB nunca é bloqueado, e capability ausente segue sem teto. `config/monitoramento_oab.php` nasce com `publico=false` (`MONITORAMENTO_OAB_PUBLICO`) — a chave que `MonitoramentoOab::janelaPublica()` já lia sem o arquivo existir. Conferido: `/app/oab` não é rota pessoal, então `ResolveAccountContext` já troca o ator pelo dono antes do controller — `Auth::id()` no `store()` é o DONO, e contar por ele é a mesma coluna que o `firstOrCreate` grava. Teste: `tests/Feature/Oab/OabTetoPlanoTest.php`.

## Complemento da inscrição e carteira retomável — 08/10/2026

- [x] Cadastro aceita complemento explícito N/A/B/S, preservado em `oabs_monitoradas.complemento` e na unicidade por conta/número/UF/letra. Não altera números existentes nem infere letra. `Oab::completa()`/rotulagem/máscara preservam identidade; leitores de portais sem contrato complementar continuam usando `Oab::de()` e recusando letras.
- [x] DJEN consulta UF+número+letra e confirma destinatário exato antes de importar uma inscrição complementar. Cancelamento já conhecido continua válido mesmo sem destinatários. Cotas contam inscrições distintas; fixtures de cadastro agora usam plano com cota e testes de janela fechada declaram o gate fechado explicitamente.
- [x] Carteira TJGO integrada por inscrição completa, com checkpoint `carteira_tjgo` transacional junto aos vínculos. Quatro páginas por job; continuidade agendada cinco segundos depois, proteção de sobreposição por OAB e reinício ao editar estados. Não sobrescreve fichas/monitoramento; grau só quando declarado pela ficha.
- [x] Cobertura da tela/modal calculada por inscrição. Limite total 40 páginas, sigilosos e acervos externos mantêm GO parcial; limite/falha não carimbam `carteira_buscada_em`. Limite aparece como Parcial e encerra polling, sem declarar acervo completo.
- [ ] Nova homologação ao vivo da carteira completa pela fila/origem ainda pendente; detalhes judiciais e limites ficam na [ficha TJGO](../../provedores/tjgo/README.md#cadastro-e-carteira-oab--08102026).

Log: 2026-10-20 — Carteira da OAB, "Processos encontrados" e contagem por estado deixam de mostrar processo excluído/arquivado (a lista usava `withoutGlobalScopes()` e a contagem por UF um join cru); agora batem com o "N processos" do cabeçalho. +1 teste em `OabTelaTest`.

Log: 2026-10-20 — Processo novo do DJEN/carteira herda a pasta do processo principal (`ParteDoProcesso::herdarNaCarteiraOab`), sem cair na empresa própria; o resto fica em "Sem cliente vinculado" no acervo. O DJEN não traz CPF/CNPJ das partes, então não há casamento por documento. Detalhe em [acervo por cliente](acervo-por-cliente.md#sem-vínculo-virou-balde-de-conserto-2026-09-16).

Log: 2026-10-08 — Cadastro com complemento, DJEN exato e carteira GO retomável implementados/testados; revisão visual desktop/celular claro/escuro, sem cadastro de cliente nem consultas pagas nesta rodada.


### Limite DJEN/TJGO das inscrições com letra — 08/10/2026

A grafia completa foi comprovada no DJEN nacional em itens STJ. No recorte TJGO, duas
inscrições A/S retornaram zero, enquanto critérios sem letra retornaram publicações com
número/UF sem complemento. Importação exata mantém identidade; omissão da letra na origem
pode impedir associação de publicações à inscrição complementar. Não inferir equivalência
nem tratar count zero como prova de ausência de intimações. [Provas e pendência](../../provedores/tjgo/README.md#limite-observado-no-djen-tjgo--08102026).
