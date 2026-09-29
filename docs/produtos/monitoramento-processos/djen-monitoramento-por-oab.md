---
status: pendente
atualizado: 2026-09-29
owner: OficialData
tags: [produtos, monitoramento-processos, djen, oab, prazos, alerta]
---

# DJEN — monitoramento por OAB e detecção de prazo

> **NADA CONSTRUÍDO.** Este doc é a especificação. Medições de 2026-09-02 (§A API) e de
> 2026-09-29 (§Acervo por OAB — o veredito sobre "ilimitado por OAB"), reproduzíveis pelos comandos
> e scripts citados.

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

### F3 — monitoramento por OAB (produto novo)
Assinatura de uma OAB, varredura diária por `dataDisponibilizacao`, alerta com as intimações do dia.
Não existe hoje: o monitoramento é por processo (`Processo`) e por parte (`VigilanciaParte`).
Precisa de modelo próprio, tela e cobrança.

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
Scripts em `assets-privados/djen-oab-medicao/` (`djen_oab.py`, `esaj_oab.py`, `analise.py`,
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
