---
status: concluido
atualizado: 2026-10-04
owner: OficialData
tags: [rpa, pje, tribunais, consulta-processual, monitoramento, tjba]
---

# PJe — consulta pública por CPF/CNPJ da parte

> **Estado: CONSTRUÍDO E NO AR.** O contrato abaixo foi medido em 2026-09-02 e implementado logo
> depois: `src/pje/consulta.js` no `oficialdata-rpa-1` e a família
> `App\Services\Consultas\Fontes\Advocacia\PjeProcessosFonteBase` no Laravel, com uma classe por
> tribunal — **TJMG, TJMA, TJPE, TRF1 e TRF6**, cada uma com o smoke que a autoriza no próprio
> docblock. O texto seguia dizendo "não construído" e foi corrigido em 2026-09-08, na auditoria do
> lote 570.

## O captcha: o guard errou, não a origem

**Atualização TJBA em 2026-10-04:** o Laravel consulta PJe 1º/2º por HTTP com Tencent
resolvido pelo 2Captcha, sem proxy nos smokes positivos. Fontes ativas por número, com
44/44 e 16/16 movimentos. Descoberta por CPF/CNPJ, nome e OAB bloqueada: a segunda página
nativa perde o filtro. [Contrato e evidências](../../provedores/tjba/sistemas.md).
As observações de setembro abaixo descrevem a família RPA daquela medição.

🔴 **Nenhum dos portais medidos tem o reCAPTCHA ligado** — o `if` que decide é literalmente
`if (false)` em todos. A primeira versão do guard comparava o literal `if (false) { grecaptcha` e
reprovava com `CAPTCHA_VISIVEL` os portais da família `hcaptcha` (TJBA, TRF1, TRF6): três tribunais
GRATUITOS declarados como fechados por defeito nosso. Hoje a comparação é regex e aceita as três
famílias. Fora mesmo seguem TJRR e TRF5, que rodam uma versão de PJe sem `executarReCaptcha()`.
**Remedido em 15/11/2026:** o TRF5 mudou para `pje{1,2}g.trf5.jus.br/pjeconsulta` e hoje tem `if (false)`;
o 2º grau roda pelo `pje_legado` ([ledger](../../provedores/trf5/smokes.md)).

### 🔴 O TJBA: a causa era outra, e foi medida em 2026-09-19

O `config.js` do RPA registra o TJBA em `portaisPendentes.naoDevolveResultado` com a hipótese
*"campo obrigatório escondido?"* — zero resultados para Bradesco, Banco do Brasil, Telefônica e até
para o nome "MARIA", medido em 2026-09-02. **A hipótese está errada.** Remedido com o Chrome honesto
do `oficialdata-rpa-1`: o documento é digitado e mascarado corretamente
(`02.558.157/0001-62`), o `searchProcessos` é clicado e a busca falha **porque a página serve
Tencent TCaptcha** — `tcaptcha_iframe_dy` visível, 150 px de altura, de
`https://ca.turing.captcha.qcloud.com/TCaptcha-global.js`. Não é reCAPTCHA nem hCaptcha: é um
desafio de outra família, que o solucionador do RPA não resolvia naquela medição.
Desde 2026-10-04, `TencentCaptcha` resolve essa família na integração Laravel do TJBA.

⚠️ **E o veredito de 02/09 nasceu na MESMA corrida cujo outro veredito caiu** (o `CAPTCHA_VISIVEL`
por defeito do guard, corrigido logo depois). Medição contaminada por bug nosso merece remedição
antes de virar "este tribunal não dá" — foi o que devolveu a causa real aqui.

⚠️ **`portaisPendentes` está declarado DUAS VEZES** no mesmo objeto de `config.js` (por volta das
linhas 317 e 345). Em JS a segunda declaração vence em silêncio, então
`naoDevolveResultado: ['tjba']` é descartado em tempo de execução. Ninguém consome a chave hoje, o
que impede o bug de morder — mas o fato medido some do objeto. O fonte do RPA **não vive neste
repositório** (vem da imagem `felipedaige/oficialdata:rpa-*`), então a correção é lá.

## O limite conhecido: não há comprovante da ORIGEM

⚠️ As fontes desta família implementam `FonteSemComprovanteDaOrigem`. Diferente do e-SAJ — que
arquiva a página do tribunal com URL, params, HTTP, tamanho e `sha256` —, aqui o "nada consta" sai
num PDF **sintético**, escrito por nós. É por isso que as guardas do container não são opcionais:
captcha conferido a cada consulta, documento relido no campo antes de submeter e página de
manutenção reconhecida. Sem página arquivada, leitura que falhou em silêncio é indistinguível de
acervo vazio.

## Por que navegador, e não HTTP direto

**Limitação do submit testado em setembro, não uma regra geral do PJe.** No TJBA,
HTTP foi comprovado em 2026-10-04 preservando cookies/ViewState, ação dinâmica,
`AJAXREQUEST=_viewRoot`, `AJAX:EVENTS_COUNT=1` e ticket/randstr Tencent. Sem contador
AJAX pode voltar tabela vazia sem contagem; isso é falha de leitura, nunca ausência.
No teste anterior, o botão de busca fazia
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

🔴 **CORRIGIDO em 2026-09-11 — "30 resultados" não é contagem, é o que a tela exibe.** Oito medições
em cinco tribunais deram exatamente 30: Telefônica (TJMG, TRF1, TRF6), Bradesco (TJMA), Banco do
Brasil e Telefônica (TJPE), INSS no TRF1 e Itaú no TJMG — o INSS é o réu mais processado da Justiça
Federal. O `regexTotal` lê o texto `N resultados encontrados` da própria página, e o robô não
percorre a relação além dela. ~~Se o portal limita a busca em 30 ou pagina de 30 em 30 segue **em
aberto**.~~ 🟢 **RESPONDIDO em 2026-09-19: ele PAGINA de 30 em 30, e o robô é que não paginava.**
⚠️ Vale para a consulta pública **2.x** (TJDFT). A **1.x** do TRF1 NÃO pagina — teto de 30, os mais
antigos, sem `Datascroller` na relação; a saída lá é a partição por data de autuação
(`docs/provedores/trf1/pje-consulta-publica.md`, medido em 2026-10-16).
A prova veio do PJe **2.x**, que serve a mesma consulta por API REST e publica o que a 1.x esconde:
`pageInfo {"current":1,"last":10,"size":30,"count":300}` no TJDFT. **`size: 30` é o tamanho da
PÁGINA**, e `page=0,1,2` devolvem processos diferentes — nada ali é teto de acervo. O teto real é
outro número, varia por instalação (300 no TJDFT, 30 no TRF3) e a origem o declara em `messages[]`.
Ficha da família nova: [`pje-consulta-publica-v2.md`](pje-consulta-publica-v2.md).
A fonte afirmava "30 processo(s) localizado(s) na origem" como se fosse o acervo; hoje
`PjeProcessosFonteBase::LIMITE_DA_TELA` marca `relacao_limitada`, a mensagem diz que o número é o que
a tela mostra e o chip do card sai `30+ processos`. Testes: `tests/Unit/Advocacia/PjeMensagemLimiteTelaTest.php`.

🔴 **FORA DE VENDA desde 2026-09-11** (decisão do Felipe: "prefiro não vender do que vender algo
incompleto"). As 5 fontes estão em `advocacia.fontes_em_manutencao`, e o `TribunalRouter::vendavel()`
faz a mesma pergunta — então monitoramento e vigilância da parte também pararam de oferecer TJMG,
TJMA, TJPE e TRF1. O TRF6 passou ao eproc. Elas seguem `pronta()`: o kit de conferência continua
rodando. Ver `docs/verticais/advocacia/conferencia-tribunais.md`.

⚠️ **Ainda abertos, medidos no mesmo dia:**
- **Os 30 são os mais antigos.** TRF1 entregou processos de 1968 a 1990; TJMG, de 1988 a 1996. Somado
  ao limite, processo recente nunca aparece numa parte com acervo grande.
- **TRF1 sem polos.** A ficha volta com `janela.polo_ativo.declarados = null` e as 25 linhas dizem
  "0 no polo ativo, 0 no passivo" — sobre o INSS, que é parte em todas.
- **Partes só contadas** ("1 no polo ativo, 3 no passivo"), nunca nome nem polo do alvo.
- A relação é **estável**: duas buscas do INSS no TRF1 deram os mesmos 25, na mesma ordem.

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
