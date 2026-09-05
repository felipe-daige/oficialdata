---
status: medido-nao-construido
atualizado: 2026-09-02
owner: OficialData
tags: [rpa, pje, tribunais, consulta-processual, monitoramento]
---

# PJe — consulta pública por CPF/CNPJ da parte

> **Estado: MEDIDO E PROVADO, NÃO CONSTRUÍDO.** Busca por documento da parte e ficha completa
> reproduzidas com puppeteer no `oficialdata-rpa-1` em 2026-09-02. Nenhuma linha de produção
> escrita. Este doc é o contrato para construir.

## Por que navegador, e não HTTP direto

🔴 **A consulta pública do PJe NÃO se resolve por HTTP.** O botão de busca faz
`A4J.AJAX.Submit('fPP', event, {...})` **sem `reRender`**, então o RichFaces devolve apenas o painel
de mensagens (`<dl id="fPP:j_id265" class="rich-messages">`, vazio) e a tabela de resultados nunca
volta na resposta.

⚠️ **O sintoma engana, e custou várias tentativas:** um POST sem `AJAXREQUEST` renderiza a página
inteira com a listagem PADRÃO — **18.509.891 resultados** no TJMG. Parece que o filtro foi
ignorado; na verdade a ação de busca não rodou. Filtrar por nome da parte dá o MESMO total, que é
como se descobre que o problema é o submit e não o nome do campo.

## O fluxo que funciona (medido)

Chromium em `/usr/bin/chromium` no `oficialdata-rpa-1`, via proxy BR:

1. `goto` na URL de consulta pública, `waitUntil: networkidle2`
2. `input[name="tipoMascaraDocumento"]` — são DOIS radios, **o índice 1 é CNPJ**, o 0 é CPF.
   Não têm `value`: são apenas trocadores de máscara no cliente.
3. `type` em `[id="fPP:dpDec:documentoParte"]` com o documento **sem máscara** — a página aplica a
   máscara sozinha (verificado: `02558157000162` vira `02.558.157/0001-62`)
4. `click` em `[id="fPP:searchProcessos"]`, esperar ~9 s
5. Ler `[id$="processosTable"]`; o total sai de `/([\d.]+)\s*resultados? encontrados/`

**Smoke 2026-09-02, TJMG, CNPJ `02558157000162`: 30 resultados**, com nomes reais
(`TELEFONICA BRASIL S.A. X MEB CELULAR LTDA`), número, classe, assunto e última movimentação.

### Ficha do processo

Link no `onclick` da linha: `/pje/ConsultaPublica/DetalheProcessoConsultaPublica/listView.seam?ca=<hash>`
— token opaco por processo, **não é endereçável pelo número**. Tabelas da ficha:

| tabela (sufixo do id) | conteúdo |
|---|---|
| `processoPartesPoloAtivoResumidoList` | partes do polo ativo + advogados |
| `processoPartesPoloPassivoResumidoList` | partes do polo passivo + advogados |
| `processoEvento` | movimentos, com data e hora |
| `processoDocumentoGridTab` | documentos, com tipo e link |

## Qualidade — bate a régua do e-SAJ SP

Medido na ficha real: `INSTITUTO DEFESA COLETIVA - CNPJ: 12.0**.***/****-** (AUTOR)`,
`EMBRATEL ... (RÉU/RÉ)`, `INGRID CARVALHO SALIM - OAB MG67407 - CPF: 854.***.***-** (ADVOGADO)`,
movimentos `05/06/2026 14:04:41 - Juntada de Petição de procuração`, documentos
`DOC 402. DECISÃO (DECISÃO)`.

⚠️ Documento da parte vem **MASCARADO** na exibição. Irrelevante para o produto: busca-se POR
documento, não se lê o documento de volta.

## As duas armadilhas para quem for construir

1. 🔴 **Partes e movimentos são PAGINADOS** (`Richfaces.Datascroller`, controles `«« « 1 2 3 » »»`).
   Parar na primeira página entrega ficha truncada — exatamente o defeito que o `cposg` do TJSP
   2º grau já teve. A ficha medida tinha 3 páginas de polo passivo.
2. ⚠️ **Captcha existe no HTML mas está DESLIGADO no TJMG:** `executarReCaptcha()` é literalmente
   `if (false) { grecaptcha.execute(); return false; } executarPesquisa();`, e não há
   `data-sitekey`. **Conferir por tribunal** antes de assumir R$ 0,00 — se algum tiver o `if`
   verdadeiro, entra CapSolver (`resolverRecaptchaV2`), ~R$ 0,01, como no eproc do TJSP.

## Hosts medidos em 2026-09-02 (via proxy BR)

✅ **Mesma tela, `documentoParte` + `searchProcessos` presentes:**

| tribunal | URL |
|---|---|
| TJMG | `https://pje.tjmg.jus.br/pje/ConsultaPublica/listView.seam` |
| TJBA | `https://pje.tjba.jus.br/pje/ConsultaPublica/listView.seam` |
| TJPE | `https://pje.tjpe.jus.br/1g/ConsultaPublica/listView.seam` |
| TJMA | `https://pje.tjma.jus.br/pje/ConsultaPublica/listView.seam` |
| TJRR | `https://pje.tjrr.jus.br/pje/ConsultaPublica/listView.seam` |
| **TRF1** | `https://pje1g.trf1.jus.br/pje/ConsultaPublica/listView.seam` |
| TRF5 | `https://pje1g.trf5.jus.br/pje/ConsultaPublica/listView.seam` |
| TRF6 | `https://pje1g.trf6.jus.br/pje/ConsultaPublica/listView.seam` |

⛔ **Fora, com o motivo:** TJPI/TJAP/TJRN/TJDFT `404` · TJPA `200` de 1,6 KB e TJES `300`
(redirect) · TJPB `429` (rate-limit — **remedir**, pode entrar) · TJMT `200` de 60 KB **sem**
`documentoParte` (versão/layout diferente — vale inspeção própria) · TJPR `200` de 688 KB (é
Projudi, outra família) · TJRO/TJTO/TJSE/TJAL/TJMS/TJGO/TJDF/TJSP/TJRJ/TJSC/TJRS sem rota (rodam
e-SAJ, eproc ou Projudi).

⚠️ **TRTs NÃO estão nesse caminho.** Os 24 responderam `202`/`403`/`405` ou `200` com ~1,8 KB
(casca de SPA) em `pje.trtN.jus.br/consultaprocessual/…`. A Justiça do Trabalho migrou de tela —
exige varredura própria antes de prometer cobertura.

## Como construir, seguindo o padrão da casa

Módulo `src/pje/consulta.js` no `oficialdata-rpa-1` (padrão de `src/tjmg/`, `src/cndt/`), seletores
em `seletores.json` → `alvos.pje`, rotas em `servidor.js`, fila via `emFila`, navegador via
`comPagina`. No Laravel: `PjeProvider` + família `Fonte` derivando de uma base parametrizada por
tribunal, como `EsajProcessosFonteBase` — e implementando `FonteAutoDescrita` para não recriar as
listas paralelas (ver `App\Support\Consultas\MetadadosFonte`).

Vale a arquitetura registrada na memory: todo RPA é API consumida pelo Laravel, com fila entre os
dois; o payload devolve dados + documentos.
